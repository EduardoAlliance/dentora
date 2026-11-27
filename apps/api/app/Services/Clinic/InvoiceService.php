<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\ClinicSetting;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\Procedure;
use App\Models\Treatment;
use App\Models\TreatmentPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    private const VALUATION_CODE = 'CONS';

    public function index(array $filters): LengthAwarePaginator
    {
        return Invoice::query()
            ->with([
                'patient:id,first_name,last_name',
                'branch:id,name',
                'payments:id,invoice_id,amount,payment_method,reference,paid_at',
                'treatments:id,invoice_id,patient_id,dentist_id,procedure_id,tooth_number,surface,name,price_mxn,performed_at,status',
                'treatments.consumptions:id,treatment_id,inventory_item_id,quantity,stock_used,unit,unit_cost_mxn',
                'treatments.consumptions.item:id,name,unit',
            ])
            ->when($filters['patient_id'] ?? null, fn ($q, $v) => $q->where('patient_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['serie'] ?? null, fn ($q, $v) => $q->where('serie', $v))
            ->when(($filters['search'] ?? null) !== null, fn ($q) => $q->where('invoice_number', 'like', '%'.($filters['search']).'%'))
            ->when(($filters['from'] ?? null) !== null, fn ($q) => $q->whereDate('issued_at', '>=', $filters['from']))
            ->when(($filters['to'] ?? null) !== null, fn ($q) => $q->whereDate('issued_at', '<=', $filters['to']))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): Invoice
    {
        return DB::transaction(function () use ($data) {
            $treatments = collect();

            if (! empty($data['treatment_ids'])) {
                $treatments = Treatment::query()
                    ->whereKey($data['treatment_ids'])
                    ->where('patient_id', $data['patient_id'])
                    ->whereNull('invoice_id')
                    ->where('status', Treatment::STATUS_COMPLETED)
                    ->lockForUpdate()
                    ->get();

                if ($treatments->count() !== count($data['treatment_ids'])) {
                    throw ValidationException::withMessages([
                        'treatment_ids' => 'Algunos procedimientos ya están facturados o no pertenecen a este paciente.',
                    ]);
                }
            }

            $items = $data['items'] ?? $treatments
                ->map(fn (Treatment $treatment) => [
                    'description' => $treatment->tooth_number
                        ? "{$treatment->name} · Diente {$treatment->tooth_number}"
                        : $treatment->name,
                    'quantity' => 1,
                    'unit_price' => (float) $treatment->price_mxn,
                    'treatment_id' => $treatment->id,
                ])
                ->all();

            $totals = $this->computeTotals(
                $items,
                (float) ($data['tax_rate'] ?? 16),
                (float) ($data['discount'] ?? 0),
            );

            $createData = collect($data)->except(['treatment_ids'])->all();
            $createData['invoice_number'] = $this->nextNumber($data['serie'] ?? 'A');
            $createData['serie'] = $data['serie'] ?? 'A';
            $createData['status'] = $data['status'] ?? Invoice::STATUS_DRAFT;
            $createData['items'] = $items;

            // Frontend emite directo (status=issued): fijar fecha de emisión.
            if ($createData['status'] === Invoice::STATUS_ISSUED) {
                $createData['issued_at'] = $createData['issued_at'] ?? now();
            }

            $invoice = Invoice::create(array_merge($createData, $totals));

            if ($treatments->isNotEmpty()) {
                Treatment::whereKey($treatments->pluck('id'))
                    ->update(['invoice_id' => $invoice->id]);

                foreach ($treatments as $treatment) {
                    $this->fulfillPlanItem($treatment);
                }
            }

            return $invoice;
        });
    }

    /**
     * Cierra el lazo presupuesto ↔ tratamiento ejecutado: si el tratamiento
     * facturado coincide con un item planeado (planned) de un plan ACCEPTED
     * (mismo paciente + diente + procedimiento), PROMUEVE esa misma fila a
     * ejecutada (patrón TreatmentService::store — sin crear fila fantasma) y
     * vincula el tratamiento al plan. Así no quedan rows huérfanas
     * completed/uninvoiced que la UI de facturación ofrecería de nuevo
     * (riesgo de doble cobro).
     */
    private function fulfillPlanItem(Treatment $treatment): void
    {
        if (empty($treatment->tooth_number)) {
            return;
        }

        // Already linked to a plan — nothing to match.
        if (! empty($treatment->treatment_plan_id)) {
            return;
        }

        $query = Treatment::query()
            ->where('patient_id', $treatment->patient_id)
            ->where('status', Treatment::STATUS_PLANNED)
            ->whereNotNull('treatment_plan_id')
            ->where('tooth_number', $treatment->tooth_number)
            ->whereHas('plan', fn ($q) => $q->where('status', TreatmentPlan::STATUS_ACCEPTED));

        if (! empty($treatment->procedure_id)) {
            $query->where(function ($q) use ($treatment) {
                $q->where('procedure_id', $treatment->procedure_id);
                if (! empty($treatment->name)) {
                    $q->orWhere('name', trim($treatment->name));
                }
            });
        } elseif (! empty($treatment->name)) {
            $query->where('name', trim($treatment->name));
        } else {
            return;
        }

        $match = $query->first();

        if (! $match) {
            return;
        }

        // Close the loop with exactly ONE row per procedure: delete the
        // planned item (the executed treatment replaces it) and link the
        // executed treatment to the plan. No phantom completed row remains
        // and nothing duplicate shows up as billable again.
        $planId = $match->treatment_plan_id;
        $match->delete();

        $treatment->update(['treatment_plan_id' => $planId]);

        app(TreatmentPlanService::class)->completeIfFullyExecuted($planId);
    }

    public function update(Invoice $invoice, array $data): bool
    {
        $this->guardDraft($invoice);

        $totals = $this->computeTotals(
            $data['items'] ?? $invoice->items ?? [],
            (float) ($data['tax_rate'] ?? $invoice->tax_rate),
            (float) ($data['discount'] ?? $invoice->discount),
        );

        return DB::transaction(function () use ($invoice, $data, $totals) {
            $updateData = $data;
            $updateData['items'] = $data['items'] ?? $invoice->items;
            $updateData['tax_rate'] = $data['tax_rate'] ?? $invoice->tax_rate;
            $updateData['discount'] = $data['discount'] ?? $invoice->discount;

            return $invoice->update(array_merge($updateData, $totals));
        });
    }

    public function destroy(Invoice $invoice): void
    {
        $this->guardDraft($invoice);
        $invoice->treatments()->update(['invoice_id' => null]);
        $invoice->delete();
    }

    public function changeStatus(Invoice $invoice, string $status, ?string $reason = null): Invoice
    {
        $allowed = Invoice::TRANSITIONS[$invoice->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "No se puede pasar la factura de '{$invoice->status}' a '{$status}'.",
            ]);
        }

        if ($status === Invoice::STATUS_ISSUED) {
            $invoice->issued_at = $invoice->issued_at ?? now();
        }

            if ($status === Invoice::STATUS_CANCELLED) {
                if ($reason === null) {
                    throw ValidationException::withMessages([
                        'cancellation_reason' => 'Indica el motivo de cancelación.',
                    ]);
                }

                $invoice->cancelled_at = now();
                $invoice->cancellation_reason = $reason;

                $invoice->treatments()->update(['invoice_id' => null]);
            }

        $invoice->status = $status;
        $invoice->save();

        return $invoice;
    }

    public function valuationProcedure(): Procedure
    {
        $procedures = Procedure::active()->where('code', self::VALUATION_CODE)->limit(2)->get();

        if ($procedures->count() !== 1 || (float) $procedures->first()->default_price_mxn <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Configura un único concepto activo CONS con precio mayor a cero en el catálogo.',
            ]);
        }

        return $procedures->first();
    }

    public function payValuation(array $data): Invoice
    {
        return retry(3, fn () => DB::transaction(function () use ($data) {
            $patient = Patient::query()->lockForUpdate()->find($data['patient_id']);
            $invoice = Invoice::withTrashed()->find($data['operation_id']);
            $amount = (float) $data['amount'];
            $reference = $data['reference'] ?? null;

            if ($invoice) {
                $payment = $invoice->payments()->first();
                abort_unless(
                    ! $invoice->trashed()
                    && $invoice->status === Invoice::STATUS_PAID
                    && ($invoice->items[0]['procedure_code'] ?? null) === self::VALUATION_CODE
                    && $invoice->patient_id === $patient?->id
                    && $payment?->received_by === auth()->id()
                    && (float) $payment->amount === $amount
                    && $payment->payment_method === $data['payment_method']
                    && $payment->reference === $reference,
                    409,
                    'Este intento corresponde a un cobro con otros datos.',
                );

                return $invoice;
            }

            if (! $patient) {
                throw ValidationException::withMessages(['patient_id' => 'Selecciona un paciente de la clínica.']);
            }

            $procedure = $this->valuationProcedure();
            if ((float) $procedure->default_price_mxn !== $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'El precio de la consulta cambió. Revisa el importe actualizado.',
                ]);
            }

            $invoice = $this->store([
                'id' => $data['operation_id'],
                'patient_id' => $patient->id,
                'branch_id' => $patient->branch_id,
                'status' => Invoice::STATUS_ISSUED,
                'tax_rate' => 0,
                'items' => [[
                    'description' => $procedure->name,
                    'quantity' => 1,
                    'unit_price' => $amount,
                    'procedure_code' => self::VALUATION_CODE,
                ]],
            ]);

            $this->registerPayment($invoice, [
                'amount' => $invoice->total,
                'payment_method' => $data['payment_method'],
                'reference' => $reference,
            ]);

            return $invoice;
        }, 3), 20, fn ($error) => $error instanceof UniqueConstraintViolationException);
    }

    public function registerPayment(Invoice $invoice, array $data): Payment
    {
        if (in_array($invoice->status, [Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED, Invoice::STATUS_DRAFT], true)) {
            throw ValidationException::withMessages([
                'payment' => "No se puede registrar un pago en una factura '{$invoice->status}'.",
            ]);
        }

        $data['received_by'] = auth()->id();
        $data['paid_at'] = $data['paid_at'] ?? now();

        $payment = Payment::create($data + ['invoice_id' => $invoice->id]);

        $paidAmount = (float) $invoice->totalPaid();
        $total = (float) $invoice->total;

        $invoice->status = $paidAmount >= $total ? Invoice::STATUS_PAID : Invoice::STATUS_PARTIAL;
        $invoice->save();

        return $payment;
    }

    public function pdfHtml(Invoice $invoice): string
    {
        $invoice->load([
            'patient:id,first_name,last_name,curp',
            'branch:id,name,address,city,state,postal_code,phone',
            'treatments.dentist:id,name,professional_license,specialty',
            'treatments.consumptions.item:id,name,unit',
        ]);

        $settings = ClinicSetting::current();

        // Inline the logo as base64 so dompdf does not need remote fetching.
        $logoBase64 = null;
        if ($settings->logo_path) {
            try {
                $contents = Storage::disk('r2')->get($settings->logo_path);
                if ($contents !== null) {
                    $mime = Storage::disk('r2')->mimeType($settings->logo_path) ?: 'image/png';
                    $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($contents);
                }
            } catch (\Throwable) {
                $logoBase64 = null;
            }
        }

        return view('invoices.informative', [
            'invoice' => $invoice,
            'settings' => $settings,
            'logoBase64' => $logoBase64,
            'dentists' => $invoice->treatments
                ->map(fn ($treatment) => $treatment->dentist)
                ->filter()
                ->unique('id')
                ->values(),
            'treatmentsWithConsumptions' => $invoice->treatments
                ->filter(fn ($t) => $t->consumptions->isNotEmpty())
                ->values(),
        ])->render();
    }

    public function nextNumber(string $serie): string
    {
        $last = (int) Invoice::withTrashed()
            ->where('serie', $serie)
            ->orderByDesc(\Illuminate\Support\Facades\DB::raw('CAST(invoice_number AS UNSIGNED)'))
            ->value('invoice_number');

        return str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{subtotal: float, tax_amount: float, total: float}
     */
    private function computeTotals(array $items, float $taxRate, float $discount): array
    {
        $subtotal = collect($items)->sum(fn (array $item) => (float) $item['quantity'] * (float) $item['unit_price']);

        $base = max($subtotal - $discount, 0);
        $tax = round($base * ($taxRate / 100), 2);
        $total = round($base + $tax, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'tax_rate' => $taxRate,
            'tax_amount' => $tax,
            'discount' => round($discount, 2),
            'total' => $total,
        ];
    }

    private function guardDraft(Invoice $invoice): void
    {
        if ($invoice->status !== Invoice::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'invoice' => 'Solo se pueden editar facturas en borrador.',
            ]);
        }
    }
}

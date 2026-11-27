<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Treatment;
use App\Models\TreatmentPlan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TreatmentPlanService
{
    public function index(array $filters): LengthAwarePaginator
    {
        return TreatmentPlan::query()
            ->with([
                'patient:id,first_name,last_name',
                'dentist:id,name',
                'treatments' => fn ($q) => $q->with('procedure:id,name'),
            ])
            ->when($filters['patient_id'] ?? null, fn ($q, $v) => $q->where('patient_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();
    }

    public function store(array $data): TreatmentPlan
    {
        $treatments = $data['treatments'] ?? [];

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data, $treatments) {
            $plan = TreatmentPlan::create(collect($data)->except('treatments')->all() + [
                'total_estimated_mxn' => collect($treatments)->sum(fn (array $t) => (float) $t['price_mxn']),
            ]);

            $this->createTreatments($plan, $treatments);

            return $plan;
        });
    }

    public function update(TreatmentPlan $plan, array $data): bool
    {
        $this->guardDraft($plan);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($plan, $data) {
            $treatments = $data['treatments'] ?? null;

            unset($data['treatments']);

            if ($treatments !== null) {
                $plan->treatments()->forceDelete();
                $this->createTreatments($plan, $treatments);
                $data['total_estimated_mxn'] = collect($treatments)->sum(fn (array $t) => (float) $t['price_mxn']);
            }

            return $plan->update($data);
        });
    }

    public function destroy(TreatmentPlan $plan): void
    {
        $this->guardDraft($plan);
        $plan->delete();
    }

    public function changeStatus(TreatmentPlan $plan, string $status): TreatmentPlan
    {
        $allowed = TreatmentPlan::TRANSITIONS[$plan->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "No se puede pasar el plan de '{$plan->status}' a '{$status}'.",
            ]);
        }

        $plan->update(['status' => $status]);

        return $plan;
    }

    public function propose(TreatmentPlan $plan): TreatmentPlan
    {
        return $this->changeStatus($plan, TreatmentPlan::STATUS_PROPOSED);
    }

    public function accept(TreatmentPlan $plan, ?string $userId): TreatmentPlan
    {
        if (! in_array(
            TreatmentPlan::STATUS_ACCEPTED,
            TreatmentPlan::TRANSITIONS[$plan->status] ?? [],
            true,
        )) {
            throw ValidationException::withMessages([
                'status' => "No se puede aceptar un plan en estado '{$plan->status}'.",
            ]);
        }

        $plan->update([
            'status' => TreatmentPlan::STATUS_ACCEPTED,
            'accepted_at' => now(),
            'accepted_by' => $userId,
        ]);

        return $plan;
    }

    public function reject(TreatmentPlan $plan, string $reason): TreatmentPlan
    {
        if (! in_array(
            TreatmentPlan::STATUS_REJECTED,
            TreatmentPlan::TRANSITIONS[$plan->status] ?? [],
            true,
        )) {
            throw ValidationException::withMessages([
                'status' => "No se puede rechazar un plan en estado '{$plan->status}'.",
            ]);
        }

        $plan->update([
            'status' => TreatmentPlan::STATUS_REJECTED,
            'rejected_reason' => $reason,
        ]);

        return $plan;
    }

    /**
     * Resumen financiero del paciente para el flujo de presupuestos:
     * presupuestado pendiente (planes aceptados no ejecutados), facturado,
     * pagado y saldo. Todo informativo, sin SAT.
     */
    public function accountSummary(string $patientId): array
    {
        $budgetedPending = (float) Treatment::query()
            ->where('patient_id', $patientId)
            ->where('status', Treatment::STATUS_PLANNED)
            ->whereHas('plan', fn ($q) => $q->where('status', TreatmentPlan::STATUS_ACCEPTED))
            ->sum('price_mxn');

        $invoiced = (float) Invoice::query()
            ->where('patient_id', $patientId)
            ->whereIn('status', ['issued', 'partial', 'paid'])
            ->sum('total');

        $paidInvoiceIds = Invoice::query()
            ->where('patient_id', $patientId)
            ->whereIn('status', ['issued', 'partial', 'paid'])
            ->pluck('id');

        $paid = (float) Payment::query()
            ->whereIn('invoice_id', $paidInvoiceIds)
            ->sum('amount');

        return [
            'budgeted_pending' => round($budgetedPending, 2),
            'invoiced_total' => round($invoiced, 2),
            'paid_total' => round($paid, 2),
            'balance' => round($invoiced - $paid, 2),
        ];
    }

    public function pdfHtml(TreatmentPlan $plan): string
    {
        $plan->load([
            'patient:id,first_name,last_name,curp,phone,email',
            'dentist:id,name,professional_license,specialty',
            'treatments' => fn ($q) => $q->with('procedure:id,name'),
        ]);

        $settings = \App\Models\ClinicSetting::current();

        $logoBase64 = null;
        if ($settings->logo_path) {
            try {
                $contents = \Illuminate\Support\Facades\Storage::disk('r2')->get($settings->logo_path);
                if ($contents !== null) {
                    $mime = \Illuminate\Support\Facades\Storage::disk('r2')->mimeType($settings->logo_path) ?: 'image/png';
                    $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($contents);
                }
            } catch (\Throwable) {
                $logoBase64 = null;
            }
        }

        return view('treatment-plans.pdf', [
            'plan' => $plan,
            'settings' => $settings,
            'logoBase64' => $logoBase64,
        ])->render();
    }

    public function withTreatments(TreatmentPlan $plan): TreatmentPlan
    {
        return $plan->load(['patient:id,first_name,last_name', 'dentist:id,name', 'treatments']);
    }

    private function createTreatments(TreatmentPlan $plan, array $treatments): void
    {
        foreach ($treatments as $treatment) {
            $plan->treatments()->create($treatment + [
                'patient_id' => $plan->patient_id,
                'dentist_id' => $plan->dentist_id,
                'status' => Treatment::STATUS_PLANNED,
            ]);
        }
    }

    /**
     * Transitions an accepted plan to completed once every item is executed.
     * Safe to call after any promotion/fulfillment; no-op otherwise.
     */
    public function completeIfFullyExecuted(string $planId, bool $currentRead = false): void
    {
        $plan = TreatmentPlan::query()->when($currentRead, fn ($query) => $query->lockForUpdate())->find($planId);

        if (! $plan || $plan->status !== TreatmentPlan::STATUS_ACCEPTED) {
            return;
        }

        $pendingQuery = $plan->treatments()->where('status', Treatment::STATUS_PLANNED);
        $pending = $currentRead ? $pendingQuery->lockForUpdate()->first(['id']) !== null : $pendingQuery->exists();

        if (! $pending) {
            $plan->update(['status' => TreatmentPlan::STATUS_COMPLETED]);
        }
    }

    private function guardDraft(TreatmentPlan $plan): void
    {
        if ($plan->status !== TreatmentPlan::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'plan' => 'Solo se pueden editar planes en borrador.',
            ]);
        }
    }
}

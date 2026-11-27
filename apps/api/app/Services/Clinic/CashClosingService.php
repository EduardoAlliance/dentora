<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Http\Resources\CashClosingResource;
use App\Models\CashClosing;
use App\Models\Payment;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

class CashClosingService
{
    public function preview(string $date, ?string $branchId = null): array
    {
        $payments = $this->paymentsForDate($date, $branchId);

        $totals = ['cash' => 0.0, 'card' => 0.0, 'transfer' => 0.0];
        foreach ($payments as $payment) {
            $method = $payment->payment_method;
            if (array_key_exists($method, $totals)) {
                $totals[$method] += (float) $payment->amount;
            }
        }
        foreach ($totals as &$value) {
            $value = round($value, 2);
        }

        return [
            'date' => $date,
            'branch_id' => $branchId,
            'totals' => $totals,
            'payment_count' => $payments->count(),
            'payments' => $payments->map(function (Payment $payment) {
                return [
                    'id' => $payment->id,
                    'paid_at' => $payment->paid_at?->toISOString(),
                    'amount' => round((float) $payment->amount, 2),
                    'method' => $payment->payment_method,
                    'reference' => $payment->reference,
                    'invoice_number' => $payment->invoice?->invoice_number,
                    'patient_name' => $payment->invoice?->patient
                        ? trim(($payment->invoice->patient->first_name ?? '').' '.($payment->invoice->patient->last_name ?? ''))
                        : null,
                    'received_by_name' => $payment->receiver?->name,
                ];
            })->all(),
        ];
    }

    public function close(string $date, ?string $branchId, ?string $notes, string $userId): CashClosing
    {
        $existing = CashClosing::where('closing_date', $date)
            ->where('branch_id', $branchId)
            ->first();

        if ($existing) {
            throw new HttpResponseException(
                new JsonResponse([
                    'message' => 'Ya existe un corte de caja para esta fecha y sucursal.',
                    'data' => new CashClosingResource($existing),
                ], 422)
            );
        }

        $preview = $this->preview($date, $branchId);

        return CashClosing::create([
            'branch_id' => $branchId,
            'closing_date' => $date,
            'totals' => $preview['totals'],
            'payment_count' => $preview['payment_count'],
            'payments_detail' => $preview['payments'],
            'notes' => $notes,
            'closed_by' => $userId,
        ]);
    }

    public function history(?string $from, ?string $to, ?string $branchId)
    {
        $query = CashClosing::query()->with(['branch:id,name', 'closedBy:id,name']);

        if ($from) {
            $query->where('closing_date', '>=', $from);
        }
        if ($to) {
            $query->where('closing_date', '<=', $to);
        }
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderByDesc('closing_date')->get();
    }

    private function paymentsForDate(string $date, ?string $branchId)
    {
        $query = Payment::query()
            ->with([
                'invoice:id,invoice_number,patient_id,branch_id',
                'invoice.patient:id,first_name,last_name',
                'receiver:id,name',
            ])
            ->whereDate('paid_at', $date);

        if ($branchId) {
            $query->whereHas('invoice', fn ($q) => $q->where('branch_id', $branchId));
        }

        return $query->orderBy('paid_at')->get();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaasBillingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tenant = $this->resource['tenant'];
        $pendingPayments = $this->resource['pending_payments'];
        $paymentHistory = $this->resource['payment_history'];
        $totals = $this->resource['totals'];
        $packageInfo = $this->resource['package_info'];
        $billingStatus = $this->resource['billing_status'];
        $trialDaysRemaining = $this->resource['trial_days_remaining'];
        $nextBillingDate = $this->resource['next_billing_date'];

        return [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status,
                'billing_status' => $billingStatus,
                'billing_start_date' => $tenant->billing_start_date?->toDateString(),
                'billing_cycle_day' => $tenant->billing_cycle_day,
                'trial_days_remaining' => $trialDaysRemaining,
                'next_billing_date' => $nextBillingDate?->toDateString(),
            ],
            'package' => $packageInfo ? [
                'name' => $packageInfo['name'],
                'price' => $packageInfo['price'],
                'max_clinics' => $packageInfo['max_clinics'],
                'max_users' => $packageInfo['max_users'],
                'features' => $packageInfo['features'],
                'color' => $packageInfo['color'],
            ] : null,
            'pending_payments' => $pendingPayments->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'uuid' => $payment->uuid,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'due_date' => $payment->due_date?->toDateString(),
                    'billing_period_start' => $payment->billing_period_start?->toDateString(),
                    'billing_period_end' => $payment->billing_period_end?->toDateString(),
                    'notes' => $payment->notes,
                    'mp_preference_id' => $payment->mp_preference_id,
                    'created_at' => $payment->created_at?->toISOString(),
                ];
            }),
            'payment_history' => $paymentHistory->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'uuid' => $payment->uuid,
                    'amount' => (float) $payment->amount,
                    'status' => $payment->status,
                    'paid_at' => $payment->paid_at?->toISOString(),
                    'billing_period_start' => $payment->billing_period_start?->toDateString(),
                    'billing_period_end' => $payment->billing_period_end?->toDateString(),
                    'payment_method' => $payment->payment_method,
                    'created_at' => $payment->created_at?->toISOString(),
                ];
            }),
            'totals' => [
                'total_pending' => (float) $totals['total_pending'],
                'total_overdue' => (float) $totals['total_overdue'],
                'total_paid' => (float) $totals['total_paid'],
                'overdue_count' => (int) $totals['overdue_count'],
            ],
        ];
    }
}
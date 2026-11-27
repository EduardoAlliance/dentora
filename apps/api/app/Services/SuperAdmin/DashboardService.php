<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Plan;
use App\Models\SaasPayment;
use App\Models\Subscription;
use App\Models\Tenant;

/**
 * Métricas del SaaS para el Dashboard central.
 */
class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $subscriptions = Subscription::query()
            ->whereIn('status', ['active', 'trialing'])
            ->with('plan')
            ->get();

        $mrr = round(
            $subscriptions->where('status', 'active')->reduce(
                fn (float $carry, Subscription $s): float => $carry + (float) ($s->plan?->price_mxn ?? 0),
                0.0
            ),
            2
        );

        $debtStatuses = [
            SaasPayment::STATUS_PENDING,
            SaasPayment::STATUS_OVERDUE,
            SaasPayment::STATUS_FAILED,
        ];

        $pendingPayments = SaasPayment::query()
            ->with('tenant:id,name')
            ->whereIn('status', $debtStatuses)
            ->orderBy('due_date')
            ->limit(10)
            ->get()
            ->map(fn (SaasPayment $payment): array => $this->serializePayment($payment))
            ->values()
            ->all();

        $paymentHistory = SaasPayment::query()
            ->with('tenant:id,name')
            ->where('status', SaasPayment::STATUS_PAID)
            ->latest('paid_at')
            ->limit(10)
            ->get()
            ->map(fn (SaasPayment $payment): array => $this->serializePayment($payment))
            ->values()
            ->all();

        return [
            'total_tenants' => Tenant::count(),
            'total_active' => Tenant::where('status', 'active')->count(),
            'mrr_mxn' => $mrr,
            'trialing_count' => $subscriptions->where('status', 'trialing')->count(),
            'plans' => Plan::query()->orderBy('price_mxn')->get(['id', 'name', 'slug', 'price_mxn']),
            'per_plan' => Tenant::query()
                ->get()
                ->groupBy('plan')
                ->map(fn ($group): int => $group->count()),
            'created_last_30_days' => Tenant::where('created_at', '>=', now()->subDays(30))->count(),
            'pending_payments_total' => (float) SaasPayment::query()
                ->whereIn('status', $debtStatuses)
                ->sum('amount'),
            'pending_payments' => $pendingPayments,
            'payment_history' => $paymentHistory,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePayment(SaasPayment $payment): array
    {
        return [
            'id' => $payment->id,
            'uuid' => $payment->uuid,
            'tenant_id' => $payment->tenant_id,
            'tenant_name' => $payment->tenant?->name,
            'amount' => (float) $payment->amount,
            'status' => $payment->status,
            'due_date' => $payment->due_date?->toDateString(),
            'paid_at' => $payment->paid_at?->toISOString(),
            'billing_period_start' => $payment->billing_period_start?->toDateString(),
            'billing_period_end' => $payment->billing_period_end?->toDateString(),
            'payment_method' => $payment->payment_method,
        ];
    }
}
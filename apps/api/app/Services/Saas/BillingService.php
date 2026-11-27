<?php

declare(strict_types=1);

namespace App\Services\Saas;

use App\Models\Package;
use App\Models\SaasPayment;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class BillingService
{
    /**
     * Generate monthly payments for all tenants whose billing cycle day is today.
     *
     * @return array{payments_created: int, total_amount: float, clinics_processed: int, billing_date: string, errors: array}
     */
    public function generateMonthlyPayments(bool $force = false, ?string $tenantId = null): array
    {
        $today = Carbon::now();
        $todayDay = $today->day;

        $tenantsQuery = Tenant::where('status', 'active');

        if ($tenantId !== null) {
            $tenantsQuery->where('id', $tenantId);
        }

        if (! $force) {
            $tenantsQuery
                ->where('billing_cycle_day', $todayDay)
                ->whereNotNull('billing_start_date')
                ->where('billing_start_date', '<=', $today);
        }

        $tenantsToBill = $tenantsQuery->get();

        $paymentsCreated = 0;
        $totalAmount = 0.0;
        $errors = [];

        foreach ($tenantsToBill as $tenant) {
            try {
                // Avoid duplicate payments for the same day
                $exists = SaasPayment::where('tenant_id', $tenant->id)
                    ->whereDate('created_at', $today->toDateString())
                    ->exists();

                if ($exists) {
                    continue;
                }

                $payment = $this->createPaymentForTenant($tenant, $force);
                if ($payment) {
                    $paymentsCreated++;
                    $totalAmount += $payment->amount;

                    // Send notification to tenant admin
                    $this->sendPaymentNotification($payment);
                }
            } catch (\Exception $e) {
                $errors[] = [
                    'tenant_id' => $tenant->id,
                    'tenant_name' => $tenant->name,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'payments_created' => $paymentsCreated,
            'total_amount' => $totalAmount,
            'clinics_processed' => $tenantsToBill->count(),
            'billing_date' => $today->format('d/m/Y'),
            'errors' => $errors,
        ];
    }

    /**
     * Create a payment record for a tenant.
     */
    public function createPaymentForTenant(Tenant $tenant, bool $force = false): ?SaasPayment
    {
        $today = Carbon::now();
        $gracePeriodDays = config('saas_billing.grace_period_days', 3);
        $isFirstPayment = !$tenant->saasPayments()->exists();

        if ($isFirstPayment) {
            // First payment: from billing_start_date for 30 days
            $billingStart = $tenant->billing_start_date;
            if ($force && (! $billingStart || $billingStart->isFuture())) {
                $billingStart = $today->copy();
            }
            $billingEnd = $billingStart->copy()->addDays(29);
            $dueDate = $today->copy()->addDays($gracePeriodDays);
        } else {
            // Recurring: next 30 days from last period end
            $lastPayment = $tenant->saasPayments()
                ->orderBy('billing_period_end', 'desc')
                ->first();

            $billingStart = $lastPayment->billing_period_end->copy()->addDay();
            $billingEnd = $billingStart->copy()->addDays(29);
            $dueDate = $today->copy()->addDays($gracePeriodDays);
        }

        $packageConfig = $tenant->package_config;
        $amount = $packageConfig['price'];
        $userCount = 0; // Would need tenant DB query for actual count

        $periodDescription = $billingStart->format('d/m/Y') . ' - ' . $billingEnd->format('d/m/Y');

        $payment = SaasPayment::create([
            'tenant_id' => $tenant->id,
            'admin_id' => null, // Tenant admin UUID would go here
            'amount' => $amount,
            'status' => SaasPayment::STATUS_PENDING,
            'due_date' => $dueDate,
            'billing_period_start' => $billingStart,
            'billing_period_end' => $billingEnd,
            'user_count_snapshot' => $userCount,
            'clinic_count_snapshot' => 1,
            'notes' => ($isFirstPayment ? 'Primer pago' : 'Pago mensual')
                . " - Plan {$packageConfig['name']} - Período: {$periodDescription}",
        ]);

        return $payment;
    }

    /**
     * Check overdue payments and deactivate tenants.
     *
     * @return array{clinics_with_overdue: int, cutoff_date: string}
     */
    public function deactivateOverdueTenants(): array
    {
        $today = Carbon::now();
        $gracePeriod = config('saas_billing.grace_period_days', 3);
        $cutoffDate = $today->subDays($gracePeriod);

        $overdueTenants = Tenant::whereHas('saasPayments', function ($q) use ($cutoffDate) {
                $q->where('status', SaasPayment::STATUS_PENDING)
                    ->where('due_date', '<', $cutoffDate);
            })
            ->where('status', 'active')
            ->get();

        $deactivatedCount = 0;

        foreach ($overdueTenants as $tenant) {
            // Mark overdue payments
            $overdue = $tenant->saasPayments()
                ->where('status', SaasPayment::STATUS_PENDING)
                ->where('due_date', '<', $cutoffDate)
                ->update(['status' => SaasPayment::STATUS_OVERDUE]);

            // Deactivate tenant (blocks access)
            if ($overdue > 0) {
                $deactivatedCount += Tenant::whereKey($tenant->id)->where('status', 'active')
                    ->whereHas('saasPayments', fn ($query) => $query->where('status', SaasPayment::STATUS_OVERDUE))
                    ->update(['status' => 'inactive']);
            }
        }

        return [
            'clinics_with_overdue' => $deactivatedCount,
            'cutoff_date' => $cutoffDate->format('d/m/Y'),
        ];
    }

    /**
     * Get complete billing data for a tenant (for SuperAdmin view or tenant API).
     */
    public function getTenantBillingData(string $tenantId): array
    {
        $tenant = Tenant::with(['package', 'saasPayments'])->find($tenantId);
        if (!$tenant) {
            return [
                'tenant' => null,
                'pending_payments' => [],
                'payment_history' => [],
                'totals' => $this->getEmptyTotals(),
                'package_info' => null,
                'billing_status' => 'not_found',
            ];
        }

        return [
            'tenant' => $tenant,
            'pending_payments' => $tenant->saasPayments()
                ->whereIn('status', [SaasPayment::STATUS_PENDING, SaasPayment::STATUS_OVERDUE, SaasPayment::STATUS_FAILED])
                ->orderBy('due_date', 'asc')
                ->get(),
            'payment_history' => $tenant->saasPayments()
                ->where('status', SaasPayment::STATUS_PAID)
                ->orderBy('paid_at', 'desc')
                ->limit(10)
                ->get(),
            'totals' => $this->getClinicTotals($tenantId),
            'package_info' => $tenant->package_config,
            'billing_status' => $tenant->billing_status,
            'trial_days_remaining' => $tenant->trial_days_remaining,
            'next_billing_date' => $tenant->next_billing_date,
        ];
    }

    /**
     * Mark payment as paid (superadmin manual or webhook).
     */
    public function markPaymentAsPaid(string $paymentId, ?string $superadminId = null): bool
    {
        $payment = SaasPayment::find($paymentId);
        if (!$payment || $payment->status === SaasPayment::STATUS_PAID) {
            return false;
        }

        $payment->update([
            'status' => SaasPayment::STATUS_PAID,
            'paid_at' => now(),
            'mp_payment_id' => $payment->mp_payment_id ?? 'SUPERADMIN-' . uniqid(),
            'processed_by_user_id' => $superadminId,
            'payment_method' => $payment->payment_method ?? 'manual',
        ]);

        $this->reactivateSettledTenant($payment->tenant_id);

        return true;
    }

    /**
     * Get billing totals for a tenant.
     */
    private function getClinicTotals(string $tenantId): array
    {
        return [
            'total_pending' => SaasPayment::where('tenant_id', $tenantId)
                ->whereIn('status', [SaasPayment::STATUS_PENDING, SaasPayment::STATUS_FAILED])
                ->sum('amount'),
            'total_overdue' => SaasPayment::where('tenant_id', $tenantId)
                ->where('status', SaasPayment::STATUS_OVERDUE)
                ->sum('amount'),
            'total_paid' => SaasPayment::where('tenant_id', $tenantId)
                ->where('status', SaasPayment::STATUS_PAID)
                ->sum('amount'),
            'overdue_count' => SaasPayment::where('tenant_id', $tenantId)
                ->where('status', SaasPayment::STATUS_OVERDUE)
                ->count(),
        ];
    }

    private function getEmptyTotals(): array
    {
        return [
            'total_pending' => 0,
            'total_overdue' => 0,
            'total_paid' => 0,
            'overdue_count' => 0,
        ];
    }

    /**
     * Check if tenant has any pending/overdue payments and activate if clean.
     */
    public function reactivateSettledTenant(string $tenantId): void
    {
        Tenant::whereKey($tenantId)
            ->where('status', 'inactive')
            ->whereDoesntHave('saasPayments', fn ($query) => $query->whereIn('status', [
                SaasPayment::STATUS_PENDING,
                SaasPayment::STATUS_OVERDUE,
                SaasPayment::STATUS_FAILED,
            ]))
            ->update(['status' => 'active']);
    }

    /**
     * Send payment notification email to tenant admin.
     */
    private function sendPaymentNotification(SaasPayment $payment): void
    {
        // This would query the tenant's database for admin users
        // For now, we'll use a placeholder - the actual implementation
        // would use Tenancy to run the query in the tenant's DB context
        
        // Placeholder: In a real implementation, you'd use:
        // tenancy()->initialize($payment->tenant);
        // $admins = User::where('role', 'clinic_admin')->where('is_active', true)->get();
        // foreach ($admins as $admin) { Mail::to($admin->email)->send(new SaasPaymentCreated($payment)); }
        // tenancy()->forget();
    }
}

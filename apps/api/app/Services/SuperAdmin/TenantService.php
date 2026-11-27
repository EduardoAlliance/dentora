<?php

declare(strict_types=1);

namespace App\Services\SuperAdmin;

use App\Models\Branch;
use App\Models\Package;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantStats;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Operaciones de negocio sobre tenants (panel central).
 *
 * La creación de tenant ejecuta el pipeline de stancl (CreateDatabase →
 * MigrateDatabase → SeedDatabase) de forma síncrona vía `Tenant::create()`.
 */
class TenantService
{
    public function index(array $filters): LengthAwarePaginator
    {
        $debtStatuses = [
            \App\Models\SaasPayment::STATUS_PENDING,
            \App\Models\SaasPayment::STATUS_OVERDUE,
            \App\Models\SaasPayment::STATUS_FAILED,
        ];

        $query = Tenant::query()
            ->with(['domains', 'subscription.plan', 'package'])
            ->withCount([
                'saasPayments as pending_payments_count' => fn ($query) => $query->whereIn('status', $debtStatuses),
            ])
            ->withSum([
                'saasPayments as pending_payments_amount' => fn ($query) => $query->whereIn('status', $debtStatuses),
            ], 'amount')
            ->latest();

        if (! empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('name', 'like', "%{$filters['search']}%")
                    ->orWhere('id', 'like', "%{$filters['search']}%")
                    ->orWhere('rfc', 'like', "%{$filters['search']}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['plan'])) {
            $query->where('plan', $filters['plan']);
        }

        return $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Tenant $tenant): array => $this->serialize($tenant));
    }

    public function create(array $data): Tenant
    {
        $plan = Plan::findOrFail($data['plan_id']);
        $package = null;
        if (!empty($data['package_id'])) {
            $package = Package::find($data['package_id']);
        }

        $billingStartDate = now()->addDays(config('saas_billing.free_days', 15));
        $billingCycleDay = $billingStartDate->day;

        $tenant = Tenant::create([
            'name' => $data['name'],
            'rfc' => $data['rfc'] ?? null,
            'plan' => $plan->slug,
            'package_id' => $package?->id,
            'status' => 'active',
            'billing_start_date' => $billingStartDate,
            'billing_cycle_day' => $billingCycleDay,
            'settings' => [
                'timezone' => $data['settings']['timezone'] ?? 'America/Mexico_City',
                'currency' => 'MXN',
            ],
        ]);

        $tenant->domains()->create(['domain' => Str::lower($data['domain'])]);

        Subscription::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'trial_ends_at' => now()->addDays(14),
        ]);

        $this->createInitialAdmin($tenant, $data);

        return $tenant->fresh(['domains', 'subscription.plan', 'package']);
    }

    public function update(Tenant $tenant, array $data): Tenant
    {
        $plan = Plan::findOrFail($data['plan_id']);
        $package = null;
        if (!empty($data['package_id'])) {
            $package = Package::find($data['package_id']);
        }

        $tenant->update([
            'name' => $data['name'],
            'rfc' => $data['rfc'] ?? null,
            'plan' => $plan->slug,
            'package_id' => $package?->id,
            'status' => $data['status'],
            'settings' => [
                'timezone' => $data['settings']['timezone'] ?? $tenant->settings['timezone'] ?? 'America/Mexico_City',
                'currency' => 'MXN',
            ],
        ]);

        Subscription::updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'plan_id' => $plan->id,
                'status' => $data['status'] === 'active' ? 'active' : 'trialing',
            ]
        );

        return $tenant->fresh(['domains', 'subscription.plan', 'package']);
    }

    public function setStatus(Tenant $tenant, string $status): void
    {
        $tenant->update(['status' => $status]);

        $subscription = $tenant->subscription;
        if ($subscription !== null) {
            $subscription->update(['status' => $status === 'active' ? 'active' : 'trialing']);
        }
    }

    public function delete(Tenant $tenant): void
    {
        $tenant->delete();
    }

    private function createInitialAdmin(Tenant $tenant, array $data): void
    {
        $tenant->run(function () use ($data): void {
            $branch = Branch::firstOrCreate(
                ['slug' => 'principal'],
                ['name' => 'Sucursal Principal', 'is_active' => true]
            );

            $user = User::firstOrCreate(
                ['email' => $data['admin_email']],
                [
                    'id' => Str::uuid()->toString(),
                    'branch_id' => $branch->id,
                    'name' => $data['admin_name'],
                    'password' => $data['admin_password'],
                    'role' => 'clinic_admin',
                    'is_active' => true,
                ]
            );

            $user->assignRole('clinic_admin');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Tenant $tenant): array
    {
        try {
            $counts = TenantStats::counts($tenant);
        } catch (\Throwable) {
            $counts = ['users' => null, 'patients' => null];
        }

        $pkg = $tenant->package;
        $packageInfo = null;
        if ($pkg) {
            $packageInfo = [
                'id' => $pkg->id,
                'slug' => $pkg->slug,
                'name' => $pkg->name,
                'price' => (float) $pkg->price,
                'max_clinics' => $pkg->max_clinics,
                'max_users' => $pkg->max_users,
            ];
        }

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'rfc' => $tenant->rfc,
            'plan' => $tenant->plan,
            'package' => $packageInfo,
            'billing_status' => $tenant->billing_status,
            'billing_start_date' => $tenant->billing_start_date?->toDateString(),
            'billing_cycle_day' => $tenant->billing_cycle_day,
            'trial_days_remaining' => $tenant->trial_days_remaining,
            'next_billing_date' => $tenant->next_billing_date?->toDateString(),
            'pending_payments_count' => (int) $tenant->pending_payments_count,
            'pending_payments_amount' => (float) ($tenant->pending_payments_amount ?? 0),
            'status' => $tenant->status,
            'domain' => optional($tenant->domains()->first())->domain,
            'created_at' => $tenant->created_at?->toISOString(),
            ...$counts,
        ];
    }
}
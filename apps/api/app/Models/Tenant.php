<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

/**
 * Tenant (central table).
 *
 * Custom columns: name, rfc, plan, status, settings (JSON).
 * Billing columns: package_id, billing_start_date, billing_cycle_day.
 * `data` (JSON) is kept for stancl compatibility.
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains, SoftDeletes;

    protected $connection = 'central';

    protected $guarded = [];

    protected $casts = [
        'settings' => 'json',
        'data' => 'json',
        'billing_start_date' => 'date',
        'billing_cycle_day' => 'integer',
    ];

    /**
     * Columns stored as real DB columns; everything else goes to the `data` JSON column.
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'rfc',
            'plan',
            'package_id',
            'status',
            'settings',
            'billing_start_date',
            'billing_cycle_day',
            'created_at',
            'updated_at',
            'deleted_at',
        ];
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'tenant_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'tenant_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class, 'package_id');
    }

    public function saasPayments(): HasMany
    {
        return $this->hasMany(SaasPayment::class, 'tenant_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function allowsBillingRecovery(User $user): bool
    {
        return $this->status === 'inactive'
            && $user->is_active
            && ! $user->isPatient()
            && $user->checkPermissionTo('saas-billing.manage');
    }

    /**
     * Get package configuration with fallback to legacy plan field.
     */
    public function getPackageConfigAttribute(): array
    {
        if ($this->package_id && $this->relationLoaded('package') && $this->package) {
            return [
                'name' => $this->package->name,
                'price' => (float) $this->package->price,
                'max_clinics' => $this->package->max_clinics,
                'max_users' => $this->package->max_users,
                'features' => $this->package->features ?? [],
                'color' => $this->package->color,
            ];
        }

        if ($this->package_id && $this->package) {
            return [
                'name' => $this->package->name,
                'price' => (float) $this->package->price,
                'max_clinics' => $this->package->max_clinics,
                'max_users' => $this->package->max_users,
                'features' => $this->package->features ?? [],
                'color' => $this->package->color,
            ];
        }

        // Fallback to legacy plan field
        $planSlug = $this->plan ?? 'starter';
        $legacyPlans = [
            'starter' => ['name' => 'Starter', 'price' => 999.00, 'max_clinics' => 1, 'max_users' => 50, 'features' => ['Core'], 'color' => 'primary'],
            'pro' => ['name' => 'Pro', 'price' => 1499.00, 'max_clinics' => 3, 'max_users' => 100, 'features' => ['Core', 'Advanced'], 'color' => 'warning'],
            'enterprise' => ['name' => 'Enterprise', 'price' => 1999.00, 'max_clinics' => 10, 'max_users' => 150, 'features' => ['Core', 'Advanced', 'API'], 'color' => 'success'],
        ];

        return $legacyPlans[$planSlug] ?? $legacyPlans['starter'];
    }

    /**
     * Check if tenant can add more clinics (for multi-clinic packages).
     */
    public function canAddClinic(int $count = 1): bool
    {
        $current = 1; // Each tenant IS a clinic in current architecture
        $max = $this->package_config['max_clinics'];
        return ($current + $count) <= $max;
    }

    /**
     * Check if tenant can add more users (dentists/staff).
     * This would be checked against users in the tenant's database.
     */
    public function canAddUser(int $count = 1): bool
    {
        // This needs to be checked at runtime by querying the tenant DB
        // Placeholder - actual check happens in TenantDatabase via service
        $max = $this->package_config['max_users'];
        return $max > 0; // Simplified
    }

    /**
     * Get remaining clinic slots.
     */
    public function getRemainingClinicSlotsAttribute(): int
    {
        $max = $this->package_config['max_clinics'];
        return max(0, $max - 1); // Each tenant = 1 clinic
    }

    /**
     * Get package usage percentage (for UI).
     */
    public function getPackageUsagePercentageAttribute(): float
    {
        $max = $this->package_config['max_users'];
        return $max > 0 ? 0 : 0; // Actual count needs tenant DB query
    }

    /**
     * Check if tenant is in trial period.
     */
    public function isInTrial(): bool
    {
        if (!$this->billing_start_date) {
            return true;
        }
        return now()->lt($this->billing_start_date);
    }

    /**
     * Get days until trial ends (negative if trial ended).
     */
    public function getTrialDaysRemainingAttribute(): int
    {
        if (!$this->billing_start_date) {
            return 15;
        }

        return (int) max(0, now()->diffInDays($this->billing_start_date, false));
    }

    /**
     * Get next billing date.
     */
    public function getNextBillingDateAttribute(): ?\Carbon\Carbon
    {
        if (!$this->billing_cycle_day || !$this->billing_start_date) {
            return null;
        }

        $next = now()->day($this->billing_cycle_day);
        if ($next->isPast()) {
            $next->addMonth();
        }

        // Don't bill before billing_start_date
        if ($next->lt($this->billing_start_date)) {
            $next = $this->billing_start_date->copy()->day($this->billing_cycle_day);
            if ($next->lt($this->billing_start_date)) {
                $next->addMonth();
            }
        }

        return $next;
    }

    /**
     * Get billing status for UI.
     */
    public function getBillingStatusAttribute(): string
    {
        if (!$this->isActive()) {
            return 'inactive';
        }

        if ($this->isInTrial()) {
            return 'trial';
        }

        $pendingPayments = $this->saasPayments()
            ->whereIn('status', [SaasPayment::STATUS_PENDING, SaasPayment::STATUS_OVERDUE, SaasPayment::STATUS_FAILED])
            ->count();

        if ($pendingPayments > 0) {
            $overdue = $this->saasPayments()
                ->where('status', SaasPayment::STATUS_OVERDUE)
                ->exists();
            return $overdue ? 'overdue' : 'pending';
        }

        return 'active';
    }
}

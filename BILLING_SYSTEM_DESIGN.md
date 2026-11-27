# Billing System Design Document - Home Book → Dental Clinic SaaS

## Overview

This document describes the complete billing system architecture from the **Home Book** project (residential community management) adapted for a **Dental Clinic SaaS**. The core concept: **multi-tenant SaaS billing with free trial period, package-based pricing, automated monthly billing, and payment gateway integration (MercadoPago).**

---

## Core Business Logic

### 1. Free Trial Period (15 days default)
- When a new clinic (cerrada) is created → **15 free days**
- `billing_start_date` = creation date + 15 days
- `billing_cycle_day` = day of month of `billing_start_date`
- **No payment generated until `billing_start_date` arrives**

### 2. Package-Based Pricing
| Package | Price/Month | Max Users | Features |
|---------|------------|-----------|----------|
| Basic   | $999 MXN   | 50        | Core features |
| Premium | $1,499 MXN | 100       | Advanced reports, integrations |
| Enterprise | $1,999 MXN | 150    | API, white-label, dedicated support |

### 3. Billing Cycle (Postpaid)
- **Generation day**: `billing_cycle_day` of each month
- **Billing period**: 30 days (e.g., Jan 15 - Feb 13)
- **Due date**: End of same month + 3 days grace period
- **Deactivation**: After grace period if unpaid

### 4. Payment Flow
```
New Clinic Created
       ↓
15 Free Days (billing_start_date in future)
       ↓
Daily cron checks: billing_cycle_day == today AND billing_start_date <= today
       ↓
Generate Payment record (status: PENDING)
       ↓
Admin pays via MercadoPago → Webhook confirms
       ↓
Payment status: PAID → Clinic stays active
       ↓
If overdue + grace period → Clinic deactivated (status=false)
```

---

## Database Schema

### 1. `clinics` table (equivalent to `cerradas`)

```sql
-- Core migration
CREATE TABLE clinics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    name VARCHAR(255) NOT NULL,
    address VARCHAR(500),
    phone VARCHAR(20) NULLABLE,
    status BOOLEAN DEFAULT TRUE,           -- active/inactive (for overdue)
    package VARCHAR(50) DEFAULT 'basic',   -- legacy compat
    package_id BIGINT UNSIGNED NULLABLE,   -- FK to packages
    package_updated_at TIMESTAMP NULLABLE,
    package_updated_by BIGINT UNSIGNED NULLABLE, -- FK users
    billing_start_date DATE NULLABLE,      -- when free trial ends
    billing_cycle_day INT NULLABLE,        -- day of month (1-31)
    monto_mensualidad DECIMAL(10,2) NULLABLE, -- custom override price
    deleted_at TIMESTAMP NULLABLE,         -- soft deletes
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    
    FOREIGN KEY (package_id) REFERENCES packages(id) ON DELETE SET NULL,
    FOREIGN KEY (package_updated_by) REFERENCES users(id) ON DELETE SET NULL
);
```

### 2. `packages` table

```sql
CREATE TABLE packages (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) UNIQUE NOT NULL,      -- 'basic', 'premium', 'enterprise'
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    max_users INT NOT NULL DEFAULT 50,     -- max dentists/staff
    features JSON NULLABLE,                -- array of feature strings
    color VARCHAR(20) DEFAULT 'primary',   -- UI color
    is_active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);

-- Seed data
INSERT INTO packages (slug, name, price, max_users, features, color, sort_order) VALUES
('basic', 'Básico', 999.00, 50, '["Core Features", "Appointments", "Patient Records"]', 'primary', 1),
('premium', 'Premium', 1499.00, 100, '["All Basic", "Advanced Reports", "Integrations", "SMS Reminders"]', 'warning', 2),
('enterprise', 'Enterprise', 1999.00, 150, '["All Premium", "API Access", "White Label", "Dedicated Support", "Custom Integrations"]', 'success', 3);
```

### 3. `payments` table

```sql
CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,              -- for MercadoPago external_reference
    clinic_id BIGINT UNSIGNED NOT NULL,         -- FK clinics
    admin_id BIGINT UNSIGNED NOT NULL,          -- FK users (who owns the clinic)
    amount DECIMAL(10,2) NOT NULL,
    status VARCHAR(20) DEFAULT 'pendiente',     -- pendiente, pagado, vencido, fallido, cancelado
    due_date DATE NOT NULL,
    paid_at TIMESTAMP NULLABLE,
    billing_period_start DATE NOT NULL,
    billing_period_end DATE NOT NULL,
    billing_period VARCHAR(20) NULLABLE,        -- 'monthly', 'yearly'
    user_count_snapshot INT NOT NULL,           -- active users at billing time
    notes TEXT NULLABLE,
    processed_by_user_id BIGINT UNSIGNED NULLABLE, -- superadmin manual payment
    mp_preference_id VARCHAR(100) NULLABLE,     -- MercadoPago preference ID
    mp_payment_id VARCHAR(100) NULLABLE,        -- MercadoPago payment ID
    payment_method VARCHAR(50) NULLABLE,        -- 'mercadopago', 'manual', 'transfer'
    deleted_at TIMESTAMP NULLABLE,              -- soft deletes
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    
    FOREIGN KEY (clinic_id) REFERENCES clinics(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (processed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
);
```

### 4. `users` table (relevant fields)

```sql
-- Relevant fields for billing context
ALTER TABLE users ADD COLUMN (
    rol VARCHAR(50) NOT NULL DEFAULT 'dentist', -- 'superadmin', 'admin', 'dentist', 'receptionist'
    clinic_id BIGINT UNSIGNED NULLABLE,         -- FK clinics (NULL for superadmin)
    is_active BOOLEAN DEFAULT TRUE,
    deleted_at TIMESTAMP NULLABLE
);
```

---

## Configuration Files

### `config/payments.php`

```php
<?php

return [
    'cost_per_user' => 100.00,           // Legacy - not used with packages
    'price_per_resident' => 100.00,      // Alias for compat
    'free_days' => env('FREE_DAYS', 15), // Free trial days for new clinics
    
    // Postpaid billing (pay after using service)
    'generation_day' => 15,              // Default day if not set per clinic
    'due_date_type' => 'end_of_month',   // Payment due at end of month
    'grace_period_days' => 3,            // Days after due date before deactivation
    'billing_type' => 'postpaid',        // 'postpaid' or 'prepaid'
];
```

### `config/packages.php`

```php
<?php

return [
    'plans' => [
        'basic' => [
            'name' => 'Básico',
            'price' => 999.00,
            'max_users' => 50,
            'features' => [
                'Gestión de Citas',
                'Historial Clínico',
                'Recetas Digitales',
                'Soporte Email'
            ],
            'color' => 'primary'
        ],
        'premium' => [
            'name' => 'Premium',
            'price' => 1499.00,
            'max_users' => 100,
            'features' => [
                'Todas las Básicas',
                'Reportes Avanzados',
                'Recordatorios SMS/WhatsApp',
                'Integración Lab Externo',
                'Soporte Prioritario'
            ],
            'color' => 'warning'
        ],
        'enterprise' => [
            'name' => 'Enterprise',
            'price' => 1999.00,
            'max_users' => 150,
            'features' => [
                'Todas las Premium',
                'API Acceso',
                'White Label',
                'Multi-sede',
                'Soporte Dedicado',
                'Campos Personalizados'
            ],
            'color' => 'success'
        ]
    ],
    'default_package' => 'basic',
    'enterprise_features' => [
        'audit_logs' => true,
        'custom_branding' => true,
        'api_access' => true,
        'advanced_permissions' => true,
        'bulk_operations' => true,
        'data_export' => true,
        'custom_fields' => true,
        'white_label' => true,
    ]
];
```

### `config/services.php` (MercadoPago)

```php
'mercadopago' => [
    'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
    'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
    'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    'sandbox' => env('MERCADOPAGO_SANDBOX', true),
],
```

---

## Key Models

### `Clinic` Model (App\Models\Clinic)

```php
class Clinic extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid', 'name', 'address', 'phone', 'status',
        'package', 'package_id', 'package_updated_at', 'package_updated_by',
        'billing_start_date', 'billing_cycle_day', 'monto_mensualidad'
    ];

    protected $casts = [
        'billing_start_date' => 'date',
        'billing_cycle_day' => 'integer',
        'monto_mensualidad' => 'decimal:2',
        'status' => 'boolean',
    ];

    // Relationships
    public function users() { return $this->hasMany(User::class); }
    public function admins() { return $this->hasMany(User::class)->where('rol', 'admin'); }
    public function dentists() { return $this->hasMany(User::class)->where('rol', 'dentist'); }
    public function payments() { return $this->hasMany(Payment::class); }
    public function packageRelation() { return $this->belongsTo(Package::class, 'package_id'); }
    public function packageUpdatedBy() { return $this->belongsTo(User::class, 'package_updated_by'); }

    // Package configuration accessor
    public function getPackageConfigAttribute()
    {
        if ($this->package_id && $this->packageRelation) {
            return [
                'name' => $this->packageRelation->name,
                'price' => (float) $this->packageRelation->price,
                'max_users' => $this->packageRelation->max_users,
                'features' => $this->packageRelation->features ?? [],
                'color' => $this->packageRelation->color,
            ];
        }
        // Fallback to config
        return config('packages.plans.' . $this->package, config('packages.plans.basic'));
    }

    // Check if can add more dentists
    public function canAddDentists($count = 1)
    {
        $current = $this->dentists()->where('is_active', true)->count();
        $max = $this->package_config['max_users'];
        return ($current + $count) <= $max;
    }

    // Remaining slots
    public function getRemainingDentistSlotsAttribute()
    {
        $current = $this->dentists()->where('is_active', true)->count();
        $max = $this->package_config['max_users'];
        return max(0, $max - $current);
    }

    // Usage percentage
    public function getPackageUsagePercentageAttribute()
    {
        $current = $this->dentists()->where('is_active', true)->count();
        $max = $this->package_config['max_users'];
        return $max > 0 ? round(($current / $max) * 100, 1) : 0;
    }
}
```

### `Payment` Model (App\Models\Payment)

```php
class Payment extends Model
{
    use HasFactory, SoftDeletes;

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($payment) {
            if (empty($payment->uuid)) {
                $payment->uuid = (string) Str::uuid();
            }
        });
    }

    // Status constants
    public const STATUS_PENDING = 'pendiente';
    public const STATUS_PAID = 'pagado';
    public const STATUS_OVERDUE = 'vencido';
    public const STATUS_FAILED = 'fallido';
    public const STATUS_CANCELLED = 'cancelado';

    protected $fillable = [
        'uuid', 'clinic_id', 'admin_id', 'amount', 'status',
        'due_date', 'paid_at', 'billing_period_start', 'billing_period_end',
        'billing_period', 'user_count_snapshot', 'notes',
        'processed_by_user_id', 'mp_preference_id', 'mp_payment_id',
        'payment_method'
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'due_date' => 'date',
        'billing_period_start' => 'date',
        'billing_period_end' => 'date',
        'amount' => 'decimal:2',
    ];

    // Relationships
    public function clinic() { return $this->belongsTo(Clinic::class); }
    public function admin() { return $this->belongsTo(User::class, 'admin_id'); }
    public function processedBy() { return $this->belongsTo(User::class, 'processed_by_user_id'); }

    // Scopes
    public function scopePending($query) { return $query->where('status', self::STATUS_PENDING); }
    public function scopeOverdue($query) { return $query->where('status', self::STATUS_OVERDUE); }
    public function scopePaid($query) { return $query->where('status', self::STATUS_PAID); }
    public function scopeDebt($query) { return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_OVERDUE, self::STATUS_FAILED]); }
}
```

### `Package` Model (App\Models\Package)

```php
class Package extends Model
{
    protected $fillable = [
        'slug', 'name', 'price', 'max_users', 'features', 'color', 'is_active', 'sort_order'
    ];

    protected $casts = [
        'features' => 'array',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function clinics() { return $this->hasMany(Clinic::class); }

    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeOrdered($query) { return $query->orderBy('sort_order')->orderBy('price'); }
}
```

---

## BillingService (App\Services\BillingService)

### Core Methods

```php
class BillingService
{
    /** Generate payment for a clinic on its billing cycle day */
    public function generatePaymentForClinic(Clinic $clinic): ?Payment
    {
        $today = Carbon::now();
        $gracePeriodDays = config('payments.grace_period_days', 3);
        $isFirstPayment = !$clinic->payments()->exists();

        if ($isFirstPayment) {
            // First payment: from billing_start_date for 30 days
            $billingStart = $clinic->billing_start_date;
            $billingEnd = $billingStart->copy()->addDays(29);
            $dueDate = $today->copy()->addDays($gracePeriodDays);
        } else {
            // Recurring: next 30 days from last period end
            $lastPayment = $clinic->payments()
                ->orderBy('billing_period_end', 'desc')
                ->first();
            $billingStart = $lastPayment->billing_period_end->copy()->addDay();
            $billingEnd = $billingStart->copy()->addDays(29);
            $dueDate = $today->copy()->addDays($gracePeriodDays);
        }

        $packageConfig = $clinic->package_config;
        $amount = $clinic->monto_mensualidad ?? $packageConfig['price'];
        $userCount = $clinic->dentists()->where('is_active', true)->count();

        $periodDescription = $billingStart->format('d/m/Y') . ' - ' . $billingEnd->format('d/m/Y');

        $payment = Payment::create([
            'clinic_id' => $clinic->id,
            'admin_id' => $clinic->admins()->first()?->id,
            'amount' => $amount,
            'status' => Payment::STATUS_PENDING,
            'due_date' => $dueDate,
            'billing_period_start' => $billingStart,
            'billing_period_end' => $billingEnd,
            'user_count_snapshot' => $userCount,
            'notes' => ($isFirstPayment ? 'Primer pago' : 'Pago mensual') 
                . " - Plan {$packageConfig['name']} - Período: {$periodDescription}",
        ]);

        $this->sendPaymentNotification($payment);
        return $payment;
    }

    /** Daily cron: generate payments for clinics whose billing_cycle_day == today */
    public function generateMonthlyPayments(): array
    {
        $today = Carbon::now();
        $todayDay = $today->day;

        $clinicsToBill = Clinic::where('billing_cycle_day', $todayDay)
            ->whereNotNull('billing_start_date')
            ->where('billing_start_date', '<=', $today) // Free trial ended
            ->get();

        $paymentsCreated = 0;
        $totalAmount = 0;
        $errors = [];

        foreach ($clinicsToBill as $clinic) {
            try {
                // Avoid duplicates
                $exists = Payment::where('clinic_id', $clinic->id)
                    ->whereDate('created_at', $today->toDateString())
                    ->exists();
                if ($exists) continue;

                $payment = $this->generatePaymentForClinic($clinic);
                if ($payment) {
                    $paymentsCreated++;
                    $totalAmount += $payment->amount;
                }
            } catch (\Exception $e) {
                $errors[] = ['clinic_id' => $clinic->id, 'clinic_name' => $clinic->name, 'error' => $e->getMessage()];
            }
        }

        return [
            'payments_created' => $paymentsCreated,
            'total_amount' => $totalAmount,
            'clinics_processed' => $clinicsToBill->count(),
            'billing_date' => $today->format('d/m/Y'),
            'errors' => $errors,
        ];
    }

    /** Daily cron: check overdue payments and deactivate clinics */
    public function deactivateOverdueClinics(): array
    {
        $today = Carbon::now();
        $gracePeriod = config('payments.grace_period_days', 3);
        $cutoffDate = $today->subDays($gracePeriod);

        $overdueClinics = Clinic::whereHas('payments', function($q) use ($cutoffDate) {
            $q->where('status', Payment::STATUS_PENDING)
              ->where('due_date', '<', $cutoffDate);
        })->get();

        $deactivatedCount = 0;

        foreach ($overdueClinics as $clinic) {
            // Mark overdue payments
            $clinic->payments()
                ->where('status', Payment::STATUS_PENDING)
                ->where('due_date', '<', $cutoffDate)
                ->update(['status' => Payment::STATUS_OVERDUE]);

            // Deactivate clinic (blocks access)
            $clinic->update(['status' => false]);
            $deactivatedCount++;
        }

        return [
            'clinics_with_overdue' => $deactivatedCount,
            'cutoff_date' => $cutoffDate->format('d/m/Y'),
        ];
    }

    /** Get complete billing data for superadmin view */
    public function getClinicBillingData(int $clinicId): array
    {
        $clinic = Clinic::with(['packageRelation', 'dentists'])->find($clinicId);
        if (!$clinic) return ['clinic' => null, ...];

        return [
            'clinic' => $clinic,
            'pending_payments' => Payment::where('clinic_id', $clinicId)
                ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_OVERDUE, Payment::STATUS_FAILED])
                ->orderBy('due_date', 'asc')
                ->get(),
            'payment_history' => Payment::where('clinic_id', $clinicId)
                ->where('status', Payment::STATUS_PAID)
                ->with('processedBy')
                ->orderBy('paid_at', 'desc')
                ->limit(10)
                ->get(),
            'totals' => $this->getClinicTotals($clinicId),
            'dentist_count' => $clinic->dentists()->where('is_active', true)->count(),
            'package_info' => $clinic->package_config
        ];
    }

    /** Mark payment as paid (superadmin manual) */
    public function markPaymentAsPaid(int $paymentId, int $superadminId): bool
    {
        $payment = Payment::find($paymentId);
        if (!$payment || $payment->status === Payment::STATUS_PAID) return false;

        $payment->update([
            'status' => Payment::STATUS_PAID,
            'paid_at' => now(),
            'transaction_id' => 'SUPERADMIN-' . uniqid(),
            'processed_by_user_id' => $superadminId,
            'payment_method' => 'manual'
        ]);

        $this->checkAndActivateClinic($payment->clinic_id);
        return true;
    }

    private function checkAndActivateClinic(int $clinicId): void
    {
        $pendingCount = Payment::where('clinic_id', $clinicId)
            ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_OVERDUE, Payment::STATUS_FAILED])
            ->count();

        if ($pendingCount === 0) {
            Clinic::where('id', $clinicId)->update(['status' => true]);
        }
    }

    private function sendPaymentNotification(Payment $payment): void
    {
        $admins = $payment->clinic->admins()
            ->where('is_active', true)
            ->whereNotNull('email_verified_at')
            ->get();

        foreach ($admins as $admin) {
            Mail::to($admin->email)->send(new PaymentCreatedNotification($payment));
        }
    }

    private function getClinicTotals(int $clinicId): array
    {
        return [
            'total_pending' => Payment::where('clinic_id', $clinicId)
                ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_FAILED])
                ->sum('amount'),
            'total_overdue' => Payment::where('clinic_id', $clinicId)
                ->where('status', Payment::STATUS_OVERDUE)
                ->sum('amount'),
            'total_paid' => Payment::where('clinic_id', $clinicId)
                ->where('status', Payment::STATUS_PAID)
                ->sum('amount'),
            'overdue_count' => Payment::where('clinic_id', $clinicId)
                ->where('status', Payment::STATUS_OVERDUE)
                ->count(),
        ];
    }
}
```

---

## Console Commands

### `php artisan payments:generate-monthly`

```php
// App\Console\Commands\GenerateMonthlyPayments.php
protected $signature = 'payments:generate-monthly';
protected $description = 'Generate payments for clinics whose billing cycle day is today';

public function handle(BillingService $billingService)
{
    $stats = $billingService->generateMonthlyPayments();
    $this->info("Payments created: {$stats['payments_created']}, Total: $" . number_format($stats['total_amount'], 2));
    // Log errors if any
}
```

**Scheduled in `routes/console.php`:**
```php
Schedule::command('payments:generate-monthly')
    ->daily()
    ->at('09:00')
    ->withoutOverlapping()
    ->onOneServer();
```

### `php artisan payments:deactivate-overdue`

```php
// App\Console\Commands\DeactivateOverdueClinics.php
protected $signature = 'payments:deactivate-overdue';
protected $description = 'Deactivate clinics with overdue payments';

public function handle(BillingService $billingService)
{
    $stats = $billingService->deactivateOverdueClinics();
    $this->info("Clinics deactivated: {$stats['clinics_with_overdue']}");
}
```

**Scheduled:**
```php
Schedule::command('payments:deactivate-overdue')
    ->dailyAt('10:00')
    ->withoutOverlapping()
    ->onOneServer();
```

---

## Payment Gateway Integration (MercadoPago)

### `MercadoPagoService` (App\Services\MercadoPagoService)

**Key Methods:**
- `createCheckoutOrder(Payment $payment): string` → Returns checkout URL
- `createTestPreference(): string` → $10 MXN test payment
- `processWebhook(array $webhookData): bool` → Handles payment notifications
- `verifyWebhookSignature(...): bool` → Security validation
- `syncCerradaAccessStatus(int $clinicId)` → Activates/deactivates clinic based on debt

**Webhook Flow:**
```
MercadoPago → POST /webhook/mercadopago
              ↓
         verifyWebhookSignature()
              ↓
         getPayment(mp_payment_id)
              ↓
         switch (status):
           approved  → handlePaymentApproved() → status=PAID, activate clinic
           rejected  → handlePaymentFailed()   → status=FAILED, keep clinic inactive
           pending   → log only
```

**Webhook Route:**
```php
// routes/api.php
Route::post('/webhook/mercadopago', [MercadoPagoWebhookController::class, 'handle'])
    ->name('mercadopago.webhook');
```

---

## Frontend Components

### 1. `Billing` Livewire Component (Clinic Admin View)

**File:** `app/Livewire/Billing.php`

```php
class Billing extends Component
{
    public $dentist_count;
    public $package_info;
    public $pending_payments;
    public $payment_history;
    public $clinic;

    public function mount()
    {
        $this->loadBillingData();
        
        // Handle MercadoPago return
        if (request()->has('payment')) {
            $this->handleMercadoPagoReturn(request('payment'), request('status'));
        }
    }

    public function loadBillingData()
    {
        $admin = Auth::user();
        if (!$admin->clinic_id) { /* empty state */ return; }

        $this->clinic = Clinic::find($admin->clinic_id);
        $this->package_info = $this->clinic?->package_config;

        $this->dentist_count = User::where('clinic_id', $admin->clinic_id)
            ->where('rol', 'dentist')
            ->where('is_active', true)
            ->count();

        $this->pending_payments = Payment::where('clinic_id', $admin->clinic_id)
            ->whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_OVERDUE, Payment::STATUS_FAILED])
            ->orderBy('due_date', 'asc')
            ->get();

        $this->payment_history = Payment::where('clinic_id', $admin->clinic_id)
            ->where('status', Payment::STATUS_PAID)
            ->orderBy('paid_at', 'desc')
            ->get();
    }
}
```

**View:** `resources/views/livewire/billing.blade.php`
- Shows pending payments table with "Pagar" button
- Shows payment history
- Package info cards (current plan, dentist count vs limit)
- Integrates `PaymentModal` component

### 2. `PaymentModal` Livewire Component

**File:** `app/Livewire/Payments/PaymentModal.php`

```php
class PaymentModal extends Component
{
    public ?Payment $payment = null;
    public bool $showModal = false;
    public bool $loading = false;

    protected $listeners = ['openPaymentModal'];

    public function openPaymentModal($paymentUuid)
    {
        $this->payment = Payment::with('clinic')->where('uuid', $paymentUuid)->firstOrFail();
        $this->showModal = true;
    }

    public function initiatePayment()
    {
        $this->loading = true;
        $mercadoPagoService = new MercadoPagoService();
        $checkoutUrl = $mercadoPagoService->createCheckoutOrder($this->payment);
        $this->dispatch('redirect-to-url', url: $checkoutUrl);
    }
}
```

---

## Complete Migration Sequence

Run in order:

```bash
# 1. Create packages table
php artisan make:migration create_packages_table

# 2. Create clinics table (with billing fields)
php artisan make:migration create_clinics_table

# 3. Add package_id to clinics
php artisan make:migration add_package_id_to_clinics_table

# 4. Add billing cycle columns to clinics
php artisan make:migration add_billing_cycle_columns_to_clinics_table

# 5. Add status to clinics
php artisan make:migration add_status_to_clinics_table

# 6. Add monto_mensualidad to clinics (custom price override)
php artisan make:migration add_monto_mensualidad_to_clinics_table

# 7. Create payments table
php artisan make:migration create_payments_table

# 8. Add UUID to payments
php artisan make:migration add_uuid_to_payments_table

# 9. Add MercadoPago fields to payments
php artisan make:migration add_mercadopago_fields_to_payments_table

# 10. Run all
php artisan migrate
```

---

## Implementation Checklist for Dental Clinic SaaS

### Phase 1: Database & Models
- [ ] Create `packages` migration + seeder
- [ ] Create `clinics` migration (rename `cerradas`)
- [ ] Add billing columns to clinics
- [ ] Create `payments` migration
- [ ] Create `Clinic`, `Package`, `Payment` models
- [ ] Update `User` model (roles: superadmin, admin, dentist, receptionist)

### Phase 2: Configuration
- [ ] `config/packages.php` with dental plans
- [ ] `config/payments.php` with 15 free days
- [ ] `config/services.php` with MercadoPago credentials

### Phase 3: Services
- [ ] `BillingService` with generate/deactivate methods
- [ ] `MercadoPagoService` for checkout + webhooks
- [ ] Email notifications (`PaymentCreatedNotification`)

### Phase 4: Commands & Scheduling
- [ ] `payments:generate-monthly` command
- [ ] `payments:deactivate-overdue` command
- [ ] Schedule in `routes/console.php`

### Phase 5: Admin Interface (Superadmin)
- [ ] Clinic CRUD with package selection
- [ ] Billing dashboard per clinic
- [ ] Manual payment marking
- [ ] Package management UI

### Phase 6: Clinic Admin Interface
- [ ] Billing Livewire component
- [ ] Payment modal with MercadoPago
- [ ] Payment history view

### Phase 7: Webhooks & Security
- [ ] MercadoPago webhook endpoint
- [ ] Signature verification
- [ ] Auto-activate/deactivate on payment status

---

## Key Differences: Home Book → Dental Clinic

| Home Book | Dental Clinic SaaS |
|-----------|-------------------|
| `Cerrada` (Community) | `Clinic` |
| `Residente` (Resident) | `Dentist` / `Staff` |
| `Caseta` (Security) | `Receptionist` / `Assistant` |
| `Pluma` (Gate) | N/A (or API access) |
| Access control | Appointment/Patient access |
| QR scanning | N/A |
| Community packages | Dental practice plans |

---

## Environment Variables (.env)

```env
# Payments
FREE_DAYS=15
PAYMENTS_GRACE_PERIOD_DAYS=3

# MercadoPago
MERCADOPAGO_ACCESS_TOKEN=APP_USR-xxxxx
MERCADOPAGO_PUBLIC_KEY=APP_USR-xxxxx
MERCADOPAGO_WEBHOOK_SECRET=whsec_xxxxx
MERCADOPAGO_SANDBOX=true

# App
APP_URL=https://tu-clinica.com
```

---

## Testing Scenarios

1. **New Clinic Creation** → Verify `billing_start_date` = today + 15 days
2. **First Payment Generation** → On `billing_start_date`, payment created for 30 days
3. **Monthly Recurring** → Payment generated each month on `billing_cycle_day`
4. **MercadoPago Payment** → Webhook marks PAID, clinic stays active
5. **Overdue + Grace** → After due_date + 3 days → clinic status = false
6. **Manual Superadmin Payment** → Marks PAID, reactivates clinic
7. **Package Upgrade** → Next billing uses new package price
8. **Dentist Count Change** → Snapshot at billing time (fixed for period)

---

## Summary

This billing system provides:
- ✅ **Multi-tenant** (each clinic isolated)
- ✅ **Free trial** (configurable days)
- ✅ **Package-based pricing** (Basic/Premium/Enterprise)
- ✅ **Automated monthly billing** (cron-driven)
- ✅ **Grace period & auto-deactivation**
- ✅ **MercadoPago integration** (checkout + webhooks)
- ✅ **Superadmin override** (manual payments)
- ✅ **Complete audit trail** (soft deletes, snapshots)
- ✅ **Real-time UI** (Livewire components)

Adapt by replacing "cerrada" → "clinic", "residente" → "dentist/staff", and adjusting package features for dental workflows.
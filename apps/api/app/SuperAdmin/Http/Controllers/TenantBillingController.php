<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Models\SaasPayment;
use App\Models\Tenant;
use App\Services\Saas\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class TenantBillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billingService,
    ) {
    }

    public function show(Tenant $tenant): Response
    {
        $data = $this->billingService->getTenantBillingData($tenant->id);

        return Inertia::render('Tenants/Show', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'rfc' => $tenant->rfc,
                'status' => $tenant->status,
                'billing_status' => $data['billing_status'],
                'package_id' => $tenant->package_id,
                'plan' => $tenant->plan,
                'billing_start_date' => $tenant->billing_start_date?->toDateString(),
                'billing_cycle_day' => $tenant->billing_cycle_day,
                'trial_days_remaining' => $data['trial_days_remaining'],
                'next_billing_date' => $data['next_billing_date']?->toDateString(),
            ],
            'package' => $data['package_info'],
            'pending_payments' => $data['pending_payments']->map(function ($payment) {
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
            'payment_history' => $data['payment_history']->map(function ($payment) {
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
            'totals' => $data['totals'],
            'packages' => Package::query()->active()->ordered()->get(['id', 'slug', 'name', 'price', 'max_clinics', 'max_users', 'features', 'color']),
        ]);
    }

    public function markPaymentAsPaid(Tenant $tenant, SaasPayment $payment): RedirectResponse
    {
        abort_unless($payment->tenant_id === $tenant->id, 404);

        $marked = $this->billingService->markPaymentAsPaid($payment->id, Auth::id());

        return back()->with(
            $marked ? 'status' : 'error',
            $marked ? 'Pago marcado como pagado manualmente.' : 'El pago ya estaba marcado como pagado.'
        );
    }

    public function generatePayment(Tenant $tenant): RedirectResponse
    {
        $payment = $this->billingService->createPaymentForTenant($tenant);

        if ($payment) {
            return back()->with('status', 'Pago generado manualmente.');
        }

        return back()->with('error', 'No se pudo generar el pago.');
    }
}
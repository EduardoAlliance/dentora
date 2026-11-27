<?php

declare(strict_types=1);

use App\SuperAdmin\Http\Controllers\DashboardController;
use App\SuperAdmin\Http\Controllers\PlanController;
use App\SuperAdmin\Http\Controllers\SubscriptionController;
use App\SuperAdmin\Http\Controllers\TenantController;
use App\SuperAdmin\Http\Controllers\TenantBillingController;
use App\SuperAdmin\Http\Controllers\PackageController;
use App\SuperAdmin\Http\Controllers\SaasPaymentController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Middleware\EnsureCentralDomain;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas del DOMINIO CENTRAL — Super Admin (Inertia + React)
|--------------------------------------------------------------------------
|
| Solo se sirven en los dominios centrales (config tenancy.central_domains).
| Sesión clásica de Laravel con el guard `super_admin`. NUNCA en subdominios
| de tenant (EnsureCentralDomain los bloquea).
|
*/

Route::middleware(EnsureCentralDomain::class)->group(function () {
    // Guest
    Route::middleware('guest:super_admin')->group(function () {
        Route::get('/login', [SessionController::class, 'create'])->name('login');
        Route::post('/login', [SessionController::class, 'store']);

        Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');

        Route::get('/reset-password/{token}', [PasswordResetController::class, 'create'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'store'])->name('password.store');
    });

    // Autenticado: Super Admin
    Route::middleware(['auth:super_admin', 'super_admin'])->group(function () {
        Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // Tenants
        Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::get('/tenants/create', [TenantController::class, 'create'])->name('tenants.create');
        Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
        Route::get('/tenants/{tenant}', [TenantBillingController::class, 'show'])->name('tenants.show');
        Route::get('/tenants/{tenant}/edit', [TenantController::class, 'edit'])->name('tenants.edit');
        Route::put('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
        Route::post('/tenants/{tenant}/suspend', [TenantController::class, 'suspend'])->name('tenants.suspend');
        Route::post('/tenants/{tenant}/activate', [TenantController::class, 'activate'])->name('tenants.activate');
        Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');

        // Tenant Billing
        Route::post('/tenants/{tenant}/payments/{payment}/mark-paid', [TenantBillingController::class, 'markPaymentAsPaid'])->name('tenants.payments.mark-paid');
        Route::post('/tenants/{tenant}/generate-payment', [TenantBillingController::class, 'generatePayment'])->name('tenants.generate-payment');

        // Packages (SaaS Billing Plans)
        Route::get('/packages', [PackageController::class, 'index'])->name('packages.index');
        Route::get('/packages/create', [PackageController::class, 'create'])->name('packages.create');
        Route::post('/packages', [PackageController::class, 'store'])->name('packages.store');
        Route::get('/packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit');
        Route::put('/packages/{package}', [PackageController::class, 'update'])->name('packages.update');
        Route::delete('/packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');

        // SaaS Payments (global view)
        Route::get('/saas-payments', [SaasPaymentController::class, 'index'])->name('saas-payments.index');

        // Planes (legacy feature plans)
        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
        Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
        Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
        Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');

        // Suscripciones (solo lectura)
        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    });
});
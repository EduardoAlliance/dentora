<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreTenantRequest;
use App\Http\Requests\SuperAdmin\UpdateTenantRequest;
use App\Models\Package;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\SuperAdmin\TenantService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantService $service,
    ) {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Tenants/Index', [
            'tenants' => $this->service->index($request->only(['search', 'status', 'plan'])),
            'filters' => $request->only(['search', 'status', 'plan']),
            'plans' => Plan::query()->orderBy('price_mxn')->get(['id', 'name', 'slug']),
            'packages' => Package::query()->active()->ordered()->get(['id', 'slug', 'name', 'price']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Tenants/Create', [
            'plans' => Plan::query()->orderBy('price_mxn')->get(['id', 'name', 'price_mxn']),
            'packages' => Package::query()->active()->ordered()->get(['id', 'slug', 'name', 'price', 'max_clinics', 'max_users']),
        ]);
    }

    public function store(StoreTenantRequest $request): RedirectResponse
    {
        $tenant = $this->service->create($request->validated());

        return redirect()->route('tenants.index')->with('status', "Clínica {$tenant->name} creada. La DB del tenant se provisionó automáticamente.");
    }

    public function edit(Tenant $tenant): Response
    {
        return Inertia::render('Tenants/Edit', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'rfc' => $tenant->rfc,
                'status' => $tenant->status,
                'plan_id' => $tenant->subscription?->plan_id,
                'package_id' => $tenant->package_id,
                'settings' => $tenant->settings ?? [],
            ],
            'plans' => Plan::query()->orderBy('price_mxn')->get(['id', 'name', 'price_mxn']),
            'packages' => Package::query()->active()->ordered()->get(['id', 'slug', 'name', 'price', 'max_clinics', 'max_users']),
        ]);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant): RedirectResponse
    {
        $this->service->update($tenant, $request->validated());

        return redirect()->route('tenants.index')->with('status', 'Clínica actualizada correctamente.');
    }

    public function suspend(Tenant $tenant): RedirectResponse
    {
        $this->service->setStatus($tenant, 'suspended');

        return back()->with('status', 'Clínica suspendida.');
    }

    public function activate(Tenant $tenant): RedirectResponse
    {
        $this->service->setStatus($tenant, 'active');

        return back()->with('status', 'Clínica reactivada.');
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $this->service->delete($tenant);

        return redirect()->route('tenants.index')->with('status', 'Clínica eliminada (soft delete).');
    }
}
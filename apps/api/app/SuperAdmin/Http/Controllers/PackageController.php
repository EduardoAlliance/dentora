<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StorePackageRequest;
use App\Http\Requests\SuperAdmin\UpdatePackageRequest;
use App\Models\Package;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PackageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Packages/Index', [
            'packages' => Package::query()
                ->active()
                ->ordered()
                ->get(['id', 'slug', 'name', 'price', 'max_clinics', 'max_users', 'features', 'color', 'sort_order', 'is_active']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Packages/Create');
    }

    public function store(StorePackageRequest $request): RedirectResponse
    {
        Package::create($request->validated());

        return redirect()->route('packages.index')->with('status', 'Plan creado correctamente.');
    }

    public function edit(Package $package): Response
    {
        return Inertia::render('Packages/Edit', [
            'package' => $package,
        ]);
    }

    public function update(UpdatePackageRequest $request, Package $package): RedirectResponse
    {
        $package->update($request->validated());

        return redirect()->route('packages.index')->with('status', 'Plan actualizado correctamente.');
    }

    public function destroy(Package $package): RedirectResponse
    {
        // Check if any tenant uses this package
        if ($package->tenants()->exists()) {
            return back()->with('error', 'No se puede eliminar: hay clínicas usando este plan.');
        }

        $package->delete();

        return redirect()->route('packages.index')->with('status', 'Plan eliminado.');
    }
}
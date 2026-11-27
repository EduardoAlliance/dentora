<?php

declare(strict_types=1);

namespace App\SuperAdmin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StorePlanRequest;
use App\Http\Requests\SuperAdmin\UpdatePlanRequest;
use App\Models\Plan;
use App\Services\SuperAdmin\PlanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function __construct(
        private readonly PlanService $service,
    ) {
    }

    public function index(Request $request): Response
    {
        return Inertia::render('Plans/Index', [
            'plans' => $this->service->index($request->only(['search'])),
            'filters' => $request->only(['search']),
            'features' => PlanService::FEATURES,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Plans/Create', [
            'features' => PlanService::FEATURES,
        ]);
    }

    public function store(StorePlanRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        return redirect()->route('plans.index')->with('status', 'Plan creado correctamente.');
    }

    public function edit(Plan $plan): Response
    {
        return Inertia::render('Plans/Edit', [
            'plan' => $plan,
            'features' => PlanService::FEATURES,
        ]);
    }

    public function update(UpdatePlanRequest $request, Plan $plan): RedirectResponse
    {
        $this->service->update($plan, $request->validated());

        return redirect()->route('plans.index')->with('status', 'Plan actualizado correctamente.');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if (! $this->service->delete($plan)) {
            return back()->with('error', 'No se puede eliminar: el plan tiene suscripciones asociadas.');
        }

        return redirect()->route('plans.index')->with('status', 'Plan eliminado correctamente.');
    }
}
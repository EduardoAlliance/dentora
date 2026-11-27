<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\TreatmentPlan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TreatmentPlan\ChangeTreatmentPlanStatusRequest;
use App\Http\Requests\Api\TreatmentPlan\RejectTreatmentPlanRequest;
use App\Http\Requests\Api\TreatmentPlan\StoreTreatmentPlanRequest;
use App\Http\Resources\TreatmentPlanResource;
use App\Models\Patient;
use App\Models\TreatmentPlan;
use App\Services\Clinic\TreatmentPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TreatmentPlanController extends Controller
{
    public function __construct(
        private readonly TreatmentPlanService $plans,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return TreatmentPlanResource::collection(
            $this->plans->index($request->only(['patient_id', 'status', 'per_page']))
        );
    }

    public function store(StoreTreatmentPlanRequest $request): TreatmentPlanResource
    {
        $plan = $this->plans->store($request->validated());

        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function show(TreatmentPlan $plan): TreatmentPlanResource
    {
        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function update(StoreTreatmentPlanRequest $request, TreatmentPlan $plan): TreatmentPlanResource
    {
        $this->plans->update($plan, $request->validated());

        return new TreatmentPlanResource($this->plans->withTreatments($plan->fresh()));
    }

    public function destroy(TreatmentPlan $plan): JsonResponse
    {
        $this->plans->destroy($plan);

        return response()->json([
            'message' => 'Plan de tratamiento en borrador eliminado.',
        ]);
    }

    public function changeStatus(
        ChangeTreatmentPlanStatusRequest $request,
        TreatmentPlan $plan,
    ): TreatmentPlanResource {
        $plan = $this->plans->changeStatus($plan, $request->validated('status'));

        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function propose(TreatmentPlan $plan): TreatmentPlanResource
    {
        $plan = $this->plans->propose($plan);

        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function accept(TreatmentPlan $plan): TreatmentPlanResource
    {
        $plan = $this->plans->accept($plan, auth()->id());

        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function reject(RejectTreatmentPlanRequest $request, TreatmentPlan $plan): TreatmentPlanResource
    {
        $plan = $this->plans->reject($plan, $request->validated('reason'));

        return new TreatmentPlanResource($this->plans->withTreatments($plan));
    }

    public function downloadPdf(TreatmentPlan $plan): \Illuminate\Http\Response
    {
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($this->plans->pdfHtml($plan));

        return $pdf->download("presupuesto-{$plan->id}.pdf");
    }

    public function accountSummary(Patient $patient): JsonResponse
    {
        return response()->json([
            'data' => $this->plans->accountSummary($patient->id),
        ]);
    }
}
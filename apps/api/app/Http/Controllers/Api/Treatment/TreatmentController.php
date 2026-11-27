<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Treatment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Treatment\IndexTreatmentRequest;
use App\Http\Requests\Api\Treatment\StoreTreatmentBatchRequest;
use App\Http\Requests\Api\Treatment\StoreTreatmentRequest;
use App\Http\Resources\TreatmentResource;
use App\Models\Treatment;
use App\Services\Clinic\TreatmentService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TreatmentController extends Controller
{
    public function __construct(
        private readonly TreatmentService $treatments,
    ) {
    }

    public function index(IndexTreatmentRequest $request): AnonymousResourceCollection
    {
        $treatments = Treatment::query()
            ->with(['procedure:id,name,default_price_mxn', 'note:id,subject'])
            ->where('patient_id', $request->validated('patient_id'))
            ->when($request->boolean('uninvoiced'), fn ($q) => $q
                ->whereNull('invoice_id')
                ->where('status', Treatment::STATUS_COMPLETED))
            ->orderByDesc('performed_at')
            ->orderByDesc('created_at')
            ->get();

        return TreatmentResource::collection($treatments);
    }

    public function store(StoreTreatmentRequest $request): JsonResource
    {
        $author = $request->validated('dentist_id');
        abort_if($author && $author !== $request->user()->id && $request->user()->role !== 'clinic_admin', 403);

        return $this->resource($this->treatments->store($request->validated()));
    }

    public function storeBatch(StoreTreatmentBatchRequest $request): JsonResponse
    {
        $result = $this->treatments->storeBatch(
            $request->validated(),
            fn (Treatment $treatment) => $this->resource($treatment)->resolve($request),
        );

        return response()->json(['data' => $result], 201);
    }

    private function resource(Treatment $treatment): TreatmentResource
    {
        $treatment->matched_plan_id = $this->treatments->lastMatchedPlanId;

        return new TreatmentResource(
            $treatment->load([
                'procedure:id,name,default_price_mxn',
                'note:id,subject',
                'consumptions.item:id,name,unit',
            ])
        );
    }

    public function drafts(Request $request): JsonResponse
    {
        [$patient, $dentist, $appointment] = $this->visit($request);
        $this->treatments->authorizeVisit($patient, $dentist, $appointment);

        return response()->json(['data' => $this->treatments->editableDrafts($patient, $dentist, $appointment)
            ->get(['id', 'subject', 'created_at'])]);
    }

    public function openDraft(Request $request): JsonResponse
    {
        [$patient, $dentist, $appointment] = $this->visit($request);
        $note = $this->treatments->openDraft($patient, $dentist, $appointment);

        return response()->json(['data' => $note->only(['id', 'subject', 'created_at'])]);
    }

    private function visit(Request $request): array
    {
        $data = $request->validate([
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'dentist_id' => ['required', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
        ]);

        return [$data['patient_id'], $data['dentist_id'], $data['appointment_id'] ?? null];
    }

    public function destroy(Treatment $treatment): JsonResource
    {
        abort_unless($treatment->dentist_id === auth()->id() || auth()->user()->role === 'clinic_admin', 403);
        $this->treatments->destroy($treatment);

        return new TreatmentResource($treatment);
    }
}

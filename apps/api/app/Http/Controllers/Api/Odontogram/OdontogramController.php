<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Odontogram;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Odontogram\IndexOdontogramRequest;
use App\Http\Requests\Api\Odontogram\StoreOdontogramRequest;
use App\Http\Requests\Api\Odontogram\UpdatePeriodontalRequest;
use App\Http\Requests\Api\Odontogram\UpdateToothStatusRequest;
use App\Http\Resources\OdontogramResource;
use App\Models\Odontogram;
use App\Services\Clinic\OdontogramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OdontogramController extends Controller
{
    public function __construct(
        private readonly OdontogramService $odontograms,
    ) {
    }

    public function index(IndexOdontogramRequest $request): AnonymousResourceCollection
    {
        return OdontogramResource::collection(
            $this->odontograms->index($request->validated('patient_id'))
        );
    }

    public function store(StoreOdontogramRequest $request): OdontogramResource
    {
        $odontogram = $this->odontograms->store(
            $request->validated('patient_id'),
            $request->validated('data'),
            $request->validated('notes'),
        );

        return new OdontogramResource(
            $odontogram->load(['patient:id,first_name,last_name', 'creator:id,name'])
        );
    }

    public function show(Odontogram $odontogram): OdontogramResource
    {
        return new OdontogramResource(
            $odontogram->load(['patient:id,first_name,last_name', 'creator:id,name'])
        );
    }

    public function latest(IndexOdontogramRequest $request): JsonResponse
    {
        $odontogram = $this->odontograms->latest($request->validated('patient_id'));

        return response()->json([
            'data' => $odontogram
                ? new OdontogramResource(
                    $odontogram->load(['patient:id,first_name,last_name', 'creator:id,name'])
                )
                : null,
        ]);
    }

    /**
     * Get computed current odontogram state (treatments + diagnostic snapshots).
     * This is the "living" odontogram the dentist sees - single source of truth.
     */
    public function current(IndexOdontogramRequest $request): JsonResponse
    {
        $patientId = $request->validated('patient_id');
        $chartData = $this->odontograms->toChartData($patientId);

        return response()->json([
            'data' => $chartData,
        ]);
    }

    public function updateTooth(UpdateToothStatusRequest $request): OdontogramResource
    {
        $odontogram = $this->odontograms->updateTooth(
            $request->validated('patient_id'),
            $request->validated('tooth_number'),
            $request->validated('global_status'),
            $request->validated('notes'),
        );

        return new OdontogramResource(
            $odontogram->load(['patient:id,first_name,last_name', 'creator:id,name'])
        );
    }

    public function destroy(Odontogram $odontogram): JsonResponse
    {
        $this->odontograms->destroy($odontogram);

        return response()->json([
            'message' => 'Versión del odontograma eliminada.',
        ]);
    }

    public function periodontal(UpdatePeriodontalRequest $request): OdontogramResource
    {
        $odontogram = $this->odontograms->updatePeriodontal(
            $request->validated('patient_id'),
            $request->validated('teeth', []),
        );

        return new OdontogramResource(
            $odontogram->load(['patient:id,first_name,last_name', 'creator:id,name'])
        );
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Events\PatientRecordAccessed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Patient\IndexPatientRequest;
use App\Http\Requests\Api\Patient\StorePatientRequest;
use App\Http\Requests\Api\Patient\UpdatePatientRequest;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use App\Services\Clinic\PatientService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

/**
 * CRUD de pacientes del tenant (clínica). Soft delete habilitado.
 */
class PatientController extends Controller
{
    public function __construct(
        private readonly PatientService $patients,
    ) {
    }

    public function index(IndexPatientRequest $request): AnonymousResourceCollection
    {
        return PatientResource::collection(
            $this->patients->index($request->validated())
        );
    }

    public function store(StorePatientRequest $request): PatientResource
    {
        $patient = $this->patients->store($request->validated());

        return new PatientResource($patient->load('branch:id,name'));
    }

    public function show(Patient $patient): PatientResource
    {
        PatientRecordAccessed::dispatch($patient, Auth::user(), 'staff', request()->ip());

        return new PatientResource($patient->load('branch:id,name'));
    }

    public function update(UpdatePatientRequest $request, Patient $patient): PatientResource
    {
        $this->patients->update($patient, $request->validated());

        return new PatientResource($patient->fresh('branch:id,name'));
    }

    public function destroy(Patient $patient): JsonResponse
    {
        $this->patients->destroy($patient);

        return response()->json([
            'message' => 'Paciente eliminado correctamente.',
        ]);
    }

    public function restore(Request $request): JsonResponse
    {
        /** @var Patient $patient */
        $patient = Patient::withTrashed()->findOrFail($request->route('patient'));
        $this->patients->restore($patient);

        return response()->json([
            'message' => 'Paciente restaurado correctamente.',
            'patient' => new PatientResource($patient->load('branch:id,name')),
        ]);
    }

    public function forceDestroy(Request $request): JsonResponse
    {
        /** @var Patient $patient */
        $patient = Patient::withTrashed()->findOrFail($request->route('patient'));
        $this->patients->forceDestroy($patient);

        return response()->json([
            'message' => 'Paciente eliminado definitivamente.',
        ]);
    }
}
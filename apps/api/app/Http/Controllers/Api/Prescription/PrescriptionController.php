<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Prescription;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Prescription\StorePrescriptionRequest;
use App\Http\Requests\Api\Prescription\UpdatePrescriptionRequest;
use App\Http\Resources\PrescriptionResource;
use App\Models\Prescription;
use App\Services\Clinic\PrescriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PrescriptionController extends Controller
{
    public function __construct(
        private readonly PrescriptionService $prescriptions,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return PrescriptionResource::collection(
            $this->prescriptions->index((string) $request->query('patient_id'))
        );
    }

    public function store(StorePrescriptionRequest $request): PrescriptionResource
    {
        abort_unless($request->validated('dentist_id') === $request->user()->id || $request->user()->role === 'clinic_admin', 403);
        return new PrescriptionResource($this->prescriptions->store($request->validated()));
    }

    public function show(Prescription $prescription): PrescriptionResource
    {
        return new PrescriptionResource($this->prescriptions->show($prescription));
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription): PrescriptionResource
    {
        abort_unless($request->user()->role === 'clinic_admin' || (
            $prescription->dentist_id === $request->user()->id
            && ($request->validated('dentist_id') ?? $prescription->dentist_id) === $request->user()->id
        ), 403);
        $prescription->update($request->validated());

        return new PrescriptionResource($this->prescriptions->show($prescription->fresh()));
    }

    public function destroy(Prescription $prescription): JsonResponse
    {
        abort_unless($prescription->dentist_id === auth()->id() || auth()->user()->role === 'clinic_admin', 403);
        $this->prescriptions->destroy($prescription);

        return response()->json(['message' => 'Receta eliminada.']);
    }

    public function downloadPdf(Prescription $prescription): \Illuminate\Http\Response
    {
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($this->prescriptions->pdfHtml($prescription));

        return $pdf->download("receta-{$prescription->folio}.pdf");
    }
}

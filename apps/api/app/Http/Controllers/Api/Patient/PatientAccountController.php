<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Clinic\PatientAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class PatientAccountController extends Controller
{
    public function __construct(private readonly PatientAccountService $service)
    {
    }

    public function account(Patient $patient): JsonResponse
    {
        return response()->json([
            'data' => $this->service->account($patient),
        ]);
    }

    public function accountPdf(Patient $patient): Response
    {
        $data = $this->service->account($patient);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($this->service->pdfHtml($patient, $data));

        return $pdf->stream("estado-cuenta-{$patient->id}.pdf");
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\PatientPortal;

use App\Events\PatientRecordAccessed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PatientPortal\BookAppointmentRequest;
use App\Http\Requests\Api\PatientPortal\CancelAppointmentRequest;
use App\Http\Requests\Api\PatientPortal\UpdatePatientProfileRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\ClinicalNoteResource;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PatientResource;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\Invoice;
use App\Models\Patient;
use App\Services\Clinic\AppointmentService;
use App\Services\Clinic\InvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * API del portal del paciente. Todos los endpoints están bajo `auth:sanctum`
 * y fuerzan el aislamiento: el paciente solo accede a su propio expediente,
 * citas, historial firmado y facturas.
 */
class PatientPortalController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly InvoiceService $invoices,
    ) {
    }

    private function patient(): Patient
    {
        /** @var \App\Models\User $user */
        $user = auth()->user();
        $patient = $user->patient;

        if ($patient === null) {
            abort(404, 'No hay un expediente vinculado a tu cuenta.');
        }

        return $patient;
    }

    public function profile(): PatientResource
    {
        $patient = $this->patient();
        PatientRecordAccessed::dispatch($patient, Auth::user(), 'portal', request()->ip());

        return new PatientResource($patient);
    }

    public function updateProfile(UpdatePatientProfileRequest $request): PatientResource
    {
        $patient = $this->patient();
        $patient->update($request->validated());

        return new PatientResource($patient->fresh());
    }

    public function dashboard(): JsonResponse
    {
        $patient = $this->patient();
        PatientRecordAccessed::dispatch($patient, Auth::user(), 'portal', request()->ip());

        $nextAppointment = Appointment::query()
            ->with(['dentist:id,name', 'branch:id,name'])
            ->where('patient_id', $patient->id)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where('start_at', '>=', now())
            ->orderBy('start_at')
            ->first();

        $invoices = Invoice::query()
            ->with('payments')
            ->where('patient_id', $patient->id)
            ->get();

        $totalBilled = $invoices->sum('total');
        $totalPaid = $invoices->sum(fn (Invoice $invoice) => $invoice->payments->sum('amount'));
        $balance = max(0, $totalBilled - $totalPaid);

        return response()->json([
            'data' => [
                'next_appointment' => $nextAppointment ? new AppointmentResource($nextAppointment) : null,
                'balance' => round((float) $balance, 2),
                'invoices_count' => $invoices->count(),
                'open_invoices_count' => $invoices
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->count(),
            ],
        ]);
    }

    public function appointments(): AnonymousResourceCollection
    {
        $patient = $this->patient();

        $items = Appointment::query()
            ->with(['dentist:id,name', 'branch:id,name'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('start_at')
            ->paginate(request()->integer('per_page', 25))
            ->withQueryString();

        return AppointmentResource::collection($items);
    }

    public function bookAppointment(BookAppointmentRequest $request): AppointmentResource
    {
        $patient = $this->patient();
        $dentist = \App\Models\User::findOrFail($request->validated('dentist_id'));

        $data = $request->validated();
        $data['patient_id'] = $patient->id;
        $data['branch_id'] = $dentist->branch_id;
        $data['status'] = Appointment::STATUS_SCHEDULED;
        $data['appointment_type'] ??= 'Control';

        $appointment = $this->appointments->store($data);

        return new AppointmentResource(
            $appointment->load(['dentist:id,name', 'branch:id,name'])
        );
    }

    public function showAppointment(string $appointmentId): AppointmentResource
    {
        $appointment = Appointment::query()
            ->with(['dentist:id,name', 'branch:id,name'])
            ->where('patient_id', $this->patient()->id)
            ->findOrFail($appointmentId);

        return new AppointmentResource($appointment);
    }

    public function cancelAppointment(string $appointmentId, CancelAppointmentRequest $request): AppointmentResource
    {
        $appointment = Appointment::query()
            ->where('patient_id', $this->patient()->id)
            ->findOrFail($appointmentId);

        if (! in_array($appointment->status, Appointment::ACTIVE_STATUSES, true)) {
            abort(422, 'Solo puedes cancelar citas activas.');
        }

        if ($appointment->start_at->isPast()) {
            abort(422, 'No puedes cancelar una cita que ya ocurrió.');
        }

        $appointment = $this->appointments->changeStatus(
            $appointment,
            Appointment::STATUS_CANCELLED,
            $request->validated('cancellation_reason'),
        );

        return new AppointmentResource(
            $appointment->load(['dentist:id,name', 'branch:id,name'])
        );
    }

    public function availability(): JsonResponse
    {
        $dentistId = (string) request()->query('dentist_id');
        $from = request()->date('from');
        $to = request()->date('to');

        if (! $dentistId || ! $from || ! $to) {
            abort(422, 'dentist_id, from y to son requeridos.');
        }

        $slots = $this->appointments->availability(
            $dentistId,
            $from,
            $to,
            (int) request()->integer('tz_offset_minutes', 0),
            (int) request()->integer('duration', 30),
        );

        return response()->json([
            'data' => $slots,
            'meta' => [
                'dentist_id' => $dentistId,
                'from' => $from->startOfDay()->toISOString(),
                'to' => $to->endOfDay()->toISOString(),
            ],
        ]);
    }

    public function clinicalNotes(): AnonymousResourceCollection
    {
        $patient = $this->patient();

        $items = ClinicalNote::query()
            ->with(['dentist:id,name', 'appointment:id,start_at,appointment_type', 'treatments'])
            ->where('patient_id', $patient->id)
            ->whereNotNull('signed_at')
            ->orderByDesc('signed_at')
            ->paginate(request()->integer('per_page', 25))
            ->withQueryString();

        return ClinicalNoteResource::collection($items);
    }

    public function invoices(): AnonymousResourceCollection
    {
        $patient = $this->patient();

        $items = Invoice::query()
            ->with(['branch:id,name', 'payments.receiver:id,name'])
            ->where('patient_id', $patient->id)
            ->orderByDesc('created_at')
            ->paginate(request()->integer('per_page', 25))
            ->withQueryString();

        return InvoiceResource::collection($items);
    }

    public function showInvoice(string $invoiceId): InvoiceResource
    {
        $invoice = Invoice::query()
            ->with(['branch:id,name', 'payments.receiver:id,name', 'treatments'])
            ->where('patient_id', $this->patient()->id)
            ->findOrFail($invoiceId);

        return new InvoiceResource($invoice);
    }

    public function invoicePdf(string $invoiceId): Response
    {
        $invoice = Invoice::query()
            ->where('patient_id', $this->patient()->id)
            ->findOrFail($invoiceId);

        $pdf = Pdf::loadHTML($this->invoices->pdfHtml($invoice));

        return $pdf->download("factura-{$invoice->serie}-{$invoice->invoice_number}.pdf");
    }
}

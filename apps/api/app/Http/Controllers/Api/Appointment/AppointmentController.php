<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Appointment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Appointment\AvailabilityRequest;
use App\Http\Requests\Api\Appointment\ChangeStatusRequest;
use App\Http\Requests\Api\Appointment\IndexAppointmentRequest;
use App\Http\Requests\Api\Appointment\StoreAppointmentRequest;
use App\Http\Requests\Api\Appointment\UpdateAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Services\Clinic\AppointmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AppointmentController extends Controller
{
    public function __construct(
        private readonly AppointmentService $appointments,
    ) {
    }

    public function index(IndexAppointmentRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $validated['range'] = $request->range();
        $validated['paginate'] = $request->input('paginate', false);
        $validated['include_visit_note'] = $request->user()->can('clinical.view');

        return AppointmentResource::collection(
            $this->appointments->index($validated)
        );
    }

    public function store(StoreAppointmentRequest $request): AppointmentResource
    {
        $appointment = $this->appointments->store($request->validated());

        return new AppointmentResource(
            $appointment->load(['patient:id,first_name,last_name,phone', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function show(Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource(
            $appointment->load(['patient:id,first_name,last_name,phone', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        $this->appointments->update($appointment, $request->validated());

        return new AppointmentResource(
            $appointment->fresh(['patient:id,first_name,last_name,phone', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function destroy(Appointment $appointment): JsonResponse
    {
        $this->appointments->destroy($appointment);

        return response()->json([
            'message' => 'Cita eliminada correctamente.',
        ]);
    }

    public function changeStatus(ChangeStatusRequest $request, Appointment $appointment): AppointmentResource
    {
        $finishVisit = $request->boolean('finish_visit');
        abort_if($finishVisit && ! $request->user()->can('clinical.view'), 403);
        $appointment = $this->appointments->changeStatus(
            $appointment,
            $request->validated('status'),
            $request->validated('cancellation_reason'),
            $finishVisit,
        );

        return new AppointmentResource(
            $appointment->load(['patient:id,first_name,last_name,phone', 'dentist:id,name', 'branch:id,name'])
        );
    }

    public function availability(AvailabilityRequest $request): JsonResponse
    {
        $slots = $this->appointments->availability(
            $request->validated('dentist_id'),
            $request->date('from'),
            $request->date('to'),
            (int) ($request->validated('tz_offset_minutes') ?? 0),
            (int) ($request->validated('duration') ?? 30),
        );

        return response()->json([
            'data' => $slots,
            'meta' => [
                'dentist_id' => $request->validated('dentist_id'),
                'from' => $request->date('from')->startOfDay()->toISOString(),
                'to' => $request->date('to')->endOfDay()->toISOString(),
            ],
        ]);
    }
}

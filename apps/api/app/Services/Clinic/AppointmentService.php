<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Appointment;
use App\Models\Schedule;
use App\Models\ScheduleBlock;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\Clinic\NotificationService;
use App\Services\Calendar\GoogleCalendarService;

class AppointmentService
{
    public function index(array $filters): LengthAwarePaginator|Collection
    {
        $query = Appointment::query()
            ->with(['patient:id,first_name,last_name,phone', 'dentist:id,name', 'branch:id,name'])
            ->when($filters['include_visit_note'] ?? false, fn ($query) => $query->with(
                'visitNote:clinical_notes.id,clinical_notes.appointment_id,clinical_notes.patient_id,clinical_notes.is_locked'
            ))
            ->between(...$filters['range'])
            ->orderBy('start_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        foreach (['patient_id', 'dentist_id', 'branch_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (! empty($filters['paginate'])) {
            return $query->paginate($filters['per_page'] ?? 25)->withQueryString();
        }

        return $query->get();
    }

    public function store(array $data): Appointment
    {
        $data['appointment_type'] ??= 'Control';

        if (empty($data['confirmation_token'])) {
            $data['confirmation_token'] = Str::random(32);
        }

        $this->guardAgainstConflicts(
            Carbon::parse($data['start_at']),
            Carbon::parse($data['end_at']),
            $data['dentist_id'] ?? null,
            $data['patient_id'],
        );

        $appointment = Appointment::create($data);

        $this->notifyAppointmentCreated($appointment);

        try {
            (new GoogleCalendarService())->syncAppointment($appointment);
        } catch (\Throwable) {
        }

        return $appointment;
    }

    /**
     * Avisa al paciente por correo y crea notificaciones in-app + correo para el
     * personal (dentista asignado, recepcionistas y asistentes de la sucursal)
     * cuando se agenda una cita.
     */
    private function notifyAppointmentCreated(Appointment $appointment): void
    {
        $appointment->loadMissing(['patient', 'dentist', 'branch']);

        $patient = $appointment->patient;
        $dentist = $appointment->dentist;
        $notifications = app(NotificationService::class);

        // 1) Correo de confirmación al paciente
        if ($patient && $patient->email) {
            try {
                $notifications->send([
                    'channel' => 'email',
                    'recipient_type' => 'patient',
                    'recipient_id' => $patient->id,
                    'subject' => 'Confirmación de tu cita',
                    'body' => $this->appointmentConfirmationBody($appointment),
                    'variables' => [
                        'patient' => $patient->first_name,
                        'dentist' => $dentist?->name ?? 'la clínica',
                        'date' => $appointment->start_at?->format('d/m/Y'),
                        'time' => $appointment->start_at?->format('H:i'),
                    ],
                ]);
            } catch (\Throwable) {
                // No debe fallar el agendamiento por un problema de correo.
            }
        }

        // 2) Personal: recepcionistas/asistentes de la sucursal + dentista asignado
        $staff = User::query()
            ->where(function ($query) use ($dentist, $appointment) {
                $query->where('role', 'clinic_admin')
                    ->orWhere(function ($q) use ($appointment) {
                        $q->whereIn('role', ['receptionist', 'assistant']);
                        if ($appointment->branch_id) {
                            $q->where('branch_id', $appointment->branch_id);
                        }
                    });
                if ($dentist) {
                    $query->orWhere('id', $dentist->id);
                }
            })
            ->get();

        $title = 'Nueva cita agendada';
        $body = "El paciente {$patient?->first_name} {$patient?->last_name} agendó una cita"
            . ($dentist ? " con {$dentist->name}" : '')
            . " el {$appointment->start_at?->format('d/m/Y')} a las {$appointment->start_at?->format('H:i')}.";

        foreach ($staff as $user) {
            try {
                $notifications->push([
                    'recipient_type' => 'user',
                    'recipient_id' => $user->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient?->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }

            if ($user->email) {
                try {
                    $notifications->send([
                        'channel' => 'email',
                        'recipient_type' => 'user',
                        'recipient_id' => $user->id,
                        'subject' => 'Nueva cita agendada',
                        'body' => $this->appointmentStaffBody($appointment),
                    ]);
                } catch (\Throwable) {
                }
            }
        }

        // 3) Paciente (portal): notificación in-app de la cita agendada
        if ($patient) {
            try {
                $notifications->push([
                    'recipient_type' => 'patient',
                    'recipient_id' => $patient->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }
        }
    }

    private function appointmentConfirmationBody(Appointment $appointment): string
    {
        $dentist = $appointment->dentist;
        $branch = $appointment->branch;

        return "Hola {$appointment->patient?->first_name},\n\n"
            . "Tu cita ha sido agendada con éxito.\n\n"
            . 'Fecha: ' . ($appointment->start_at?->format('d/m/Y') ?? '—') . "\n"
            . 'Hora: ' . ($appointment->start_at?->format('H:i') ?? '—') . "\n"
            . 'Doctor(a): ' . ($dentist?->name ?? 'Por asignar') . "\n"
            . 'Sucursal: ' . ($branch?->name ?? '—') . "\n\n"
            . 'Te esperamos. Si necesitas cancelar o reprogramar, avísanos con anticipación.';
    }

    private function appointmentStaffBody(Appointment $appointment): string
    {
        $patient = $appointment->patient;
        $dentist = $appointment->dentist;
        $branch = $appointment->branch;

        return "Se ha agendado una nueva cita:\n\n"
            . 'Paciente: ' . ($patient ? "{$patient->first_name} {$patient->last_name}" : '—') . "\n"
            . 'Doctor(a): ' . ($dentist?->name ?? 'Por asignar') . "\n"
            . 'Fecha: ' . ($appointment->start_at?->format('d/m/Y') ?? '—') . "\n"
            . 'Hora: ' . ($appointment->start_at?->format('H:i') ?? '—') . "\n"
            . 'Sucursal: ' . ($branch?->name ?? '—') . "\n";
    }

    public function update(Appointment $appointment, array $data): bool
    {
        $previousStart = $appointment->start_at?->toISOString();
        $previousDentist = $appointment->dentist_id;

        $start = Carbon::parse($data['start_at']);
        $end = Carbon::parse($data['end_at']);

        $this->guardAgainstConflicts(
            $start,
            $end,
            $data['dentist_id'] ?? $appointment->dentist_id,
            $data['patient_id'],
            ignoreId: $appointment->id,
        );

        $updateData = $data;
        $updateData['patient_id'] ??= $appointment->patient_id;
        $updateData['dentist_id'] ??= $appointment->dentist_id;
        $updateData['branch_id'] ??= $appointment->branch_id;

        $updated = $appointment->update($updateData);

        if ($updated) {
            if ($previousStart !== $appointment->start_at?->toISOString()
                || $previousDentist !== $appointment->dentist_id
            ) {
                $this->notifyAppointmentRescheduled($appointment);
            }

            try {
                (new GoogleCalendarService())->syncAppointment($appointment);
            } catch (\Throwable) {
            }
        }

        return $updated;
    }

    public function destroy(Appointment $appointment): void
    {
        try {
            (new GoogleCalendarService())->deleteAppointment($appointment);
        } catch (\Throwable) {
        }

        $appointment->delete();
    }

    public function changeStatus(Appointment $appointment, string $status, ?string $reason = null, bool $finishVisit = false): Appointment
    {
        $changed = DB::transaction(function () use ($appointment, $status, $reason, $finishVisit): bool {
            $current = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $appointment->setRawAttributes($current->getAttributes(), true);

            if ($finishVisit && $appointment->status === Appointment::STATUS_COMPLETED) {
                return false;
            }

            if ($finishVisit) {
                $note = $appointment->visitNote()->first();
                if ($status !== Appointment::STATUS_COMPLETED || ! in_array($appointment->status, Appointment::ACTIVE_STATUSES, true)
                    || ! $note?->is_locked || $note->patient_id !== $appointment->patient_id) {
                    throw ValidationException::withMessages(['status' => 'La cita requiere una nota firmada y debe estar abierta.']);
                }
            } elseif (! in_array($status, self::allowedStatusFrom($appointment->status), true)) {
                throw ValidationException::withMessages([
                    'status' => "No se puede pasar la cita de '{$appointment->status}' a '{$status}'.",
                ]);
            }

            $appointment->status = $status;
            $appointment->cancellation_reason = $status === Appointment::STATUS_CANCELLED ? $reason : null;

            if ($status === Appointment::STATUS_CONFIRMED) {
                $appointment->confirmed_at = now();
            }

            $appointment->save();

            return true;
        });

        if (! $changed) {
            return $appointment;
        }

        if (in_array($status, [Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW], true)) {
            $this->notifyAppointmentCancelled($appointment, $reason);

            try {
                (new GoogleCalendarService())->deleteAppointment($appointment);
            } catch (\Throwable) {
            }
        } else {
            try {
                (new GoogleCalendarService())->syncAppointment($appointment);
            } catch (\Throwable) {
            }
        }

        return $appointment;
    }

    /**
     * Avisa al personal de la sucursal (y al paciente vía portal) cuando una
     * cita se cancela o se marca como no asistida.
     */
    private function notifyAppointmentCancelled(Appointment $appointment, ?string $reason): void
    {
        $appointment->loadMissing(['patient', 'dentist', 'branch']);

        $patient = $appointment->patient;
        $dentist = $appointment->dentist;
        $notifications = app(NotificationService::class);

        $isNoShow = $appointment->status === Appointment::STATUS_NO_SHOW;
        $title = $isNoShow ? 'Cita no asistida' : 'Cita cancelada';
        $reasonText = $reason ? " Motivo: {$reason}." : '';
        $body = "La cita de {$patient?->first_name} {$patient?->last_name}"
            . ($dentist ? " con {$dentist->name}" : '')
            . " del {$appointment->start_at?->format('d/m/Y')} a las {$appointment->start_at?->format('H:i')} fue "
            . ($isNoShow ? 'marcada como no asistida.' : 'cancelada.')
            . $reasonText;

        $staff = User::query()
            ->where(function ($query) use ($dentist, $appointment) {
                $query->where('role', 'clinic_admin')
                    ->orWhere(function ($q) use ($appointment) {
                        $q->whereIn('role', ['receptionist', 'assistant']);
                        if ($appointment->branch_id) {
                            $q->where('branch_id', $appointment->branch_id);
                        }
                    });
                if ($dentist) {
                    $query->orWhere('id', $dentist->id);
                }
            })
            ->get();

        foreach ($staff as $user) {
            try {
                $notifications->push([
                    'recipient_type' => 'user',
                    'recipient_id' => $user->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient?->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }

            if ($user->email) {
                try {
                    $notifications->send([
                        'channel' => 'email',
                        'recipient_type' => 'user',
                        'recipient_id' => $user->id,
                        'subject' => $title,
                        'body' => $body,
                    ]);
                } catch (\Throwable) {
                }
            }
        }

        if ($patient) {
            try {
                $notifications->push([
                    'recipient_type' => 'patient',
                    'recipient_id' => $patient->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }
        }
    }

    /**
     * Avisa al personal de la sucursal (y al paciente vía portal) cuando una
     * cita se reagenda (cambia de horario o de dentista asignado).
     */
    private function notifyAppointmentRescheduled(Appointment $appointment): void
    {
        $appointment->loadMissing(['patient', 'dentist', 'branch']);

        $patient = $appointment->patient;
        $dentist = $appointment->dentist;
        $notifications = app(NotificationService::class);

        $title = 'Cita reagendada';
        $body = "La cita de {$patient?->first_name} {$patient?->last_name}"
            . ($dentist ? " con {$dentist->name}" : '')
            . " ahora es el {$appointment->start_at?->format('d/m/Y')} a las {$appointment->start_at?->format('H:i')}.";

        $staff = User::query()
            ->where(function ($query) use ($dentist, $appointment) {
                $query->where('role', 'clinic_admin')
                    ->orWhere(function ($q) use ($appointment) {
                        $q->whereIn('role', ['receptionist', 'assistant']);
                        if ($appointment->branch_id) {
                            $q->where('branch_id', $appointment->branch_id);
                        }
                    });
                if ($dentist) {
                    $query->orWhere('id', $dentist->id);
                }
            })
            ->get();

        foreach ($staff as $user) {
            try {
                $notifications->push([
                    'recipient_type' => 'user',
                    'recipient_id' => $user->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient?->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }
        }

        if ($patient) {
            try {
                $notifications->push([
                    'recipient_type' => 'patient',
                    'recipient_id' => $patient->id,
                    'type' => 'appointment',
                    'title' => $title,
                    'body' => $body,
                    'data' => [
                        'appointment_id' => $appointment->id,
                        'patient_id' => $patient->id,
                        'dentist_id' => $dentist?->id,
                    ],
                ]);
            } catch (\Throwable) {
            }
        }
    }

    public function availability(string $dentistId, Carbon $from, Carbon $to, int $tzOffsetMinutes = 0, int $durationMinutes = 30): array
    {
        $schedules = Schedule::query()
            ->where('user_id', $dentistId)
            ->where('is_working_day', true)
            ->whereNull('deleted_at')
            ->get()
            ->keyBy('day_of_week');

        $blocks = ScheduleBlock::query()
            ->where('user_id', $dentistId)
            ->where('start_at', '<', $to->copy()->endOfDay())
            ->where('end_at', '>', $from->copy()->startOfDay())
            ->whereNull('deleted_at')
            ->get();

        $appointments = Appointment::query()
            ->where('dentist_id', $dentistId)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where('start_at', '<', $to->copy()->endOfDay())
            ->where('end_at', '>', $from->copy()->startOfDay())
            ->get(['start_at', 'end_at']);

        $slots = [];

        $localFrom = $from->copy()->addMinutes($tzOffsetMinutes)->startOfDay();
        $localTo = $to->copy()->addMinutes($tzOffsetMinutes)->endOfDay();

        for ($date = $localFrom->copy(); $date->lte($localTo); $date->addDay()) {
            $schedule = $schedules->get($date->dayOfWeek);

            if ($schedule === null) {
                continue;
            }

            $dayStart = $date->copy()
                ->setTimeFromTimeString($schedule->start_time)
                ->subMinutes($tzOffsetMinutes);
            $dayEnd = $date->copy()
                ->setTimeFromTimeString($schedule->end_time)
                ->subMinutes($tzOffsetMinutes);

            $busy = collect();

            if ($schedule->break_start !== null && $schedule->break_end !== null) {
                $busy->push([
                    $date->copy()
                        ->setTimeFromTimeString($schedule->break_start)
                        ->subMinutes($tzOffsetMinutes),
                    $date->copy()
                        ->setTimeFromTimeString($schedule->break_end)
                        ->subMinutes($tzOffsetMinutes),
                ]);
            }

            foreach ($blocks as $block) {
                if ($block->start_at->lte($dayEnd) && $block->end_at->gte($dayStart)) {
                    $busy->push([
                        $block->start_at->max($dayStart),
                        $block->end_at->min($dayEnd),
                    ]);
                }
            }

            foreach ($appointments as $appointment) {
                if ($appointment->start_at->lte($dayEnd) && $appointment->end_at->gte($dayStart)) {
                    $busy->push([
                        $appointment->start_at->max($dayStart),
                        $appointment->end_at->min($dayEnd),
                    ]);
                }
            }

            foreach ($this->freeIntervals($dayStart, $dayEnd, $busy) as [$freeStart, $freeEnd]) {
                for ($slotStart = $freeStart->copy(); $slotStart->lt($freeEnd); $slotStart->addMinutes($durationMinutes)) {
                    $slotEnd = $slotStart->copy()->addMinutes($durationMinutes);

                    if ($slotEnd->gt($freeEnd)) {
                        break;
                    }

                    if ($slotStart->lte(now())) {
                        continue;
                    }

                    $slots[] = [
                        'date' => $date->toDateString(),
                        'start' => $slotStart->toISOString(),
                        'end' => $slotEnd->toISOString(),
                    ];
                }
            }
        }

        return $slots;
    }

    public static function allowedStatusFrom(string $status): array
    {
        return Appointment::TRANSITIONS[$status] ?? [];
    }

    private function guardAgainstConflicts(
        Carbon $start,
        Carbon $end,
        ?string $dentistId,
        string $patientId,
        ?string $ignoreId = null,
    ): void {
        $query = Appointment::query()
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where(function ($q) use ($start, $end) {
                $q->where('start_at', '<', $end)
                    ->where('end_at', '>', $start);
            });

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        $patientConflict = (clone $query)->where('patient_id', $patientId)->exists();

        if ($patientConflict) {
            throw ValidationException::withMessages([
                'patient_id' => 'El paciente ya tiene una cita en ese horario.',
            ]);
        }

        if ($dentistId !== null) {
            $dentistConflict = (clone $query)->where('dentist_id', $dentistId)->exists();

            if ($dentistConflict) {
                throw ValidationException::withMessages([
                    'dentist_id' => 'El doctor ya tiene una cita en ese horario.',
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, array{Carbon, Carbon}>  $busy
     * @return array<int, array{Carbon, Carbon}>
     */
    private function freeIntervals(Carbon $dayStart, Carbon $dayEnd, Collection $busy): array
    {
        $intervals = $busy
            ->sortBy(fn (array $i) => $i[0]->timestamp)
            ->values();

        $free = [];
        $cursor = $dayStart;

        foreach ($intervals as [$intervalStart, $intervalEnd]) {
            if ($intervalStart->gt($cursor) && $intervalStart->lt($dayEnd)) {
                $free[] = [$cursor, $intervalStart];
            }

            $cursor = $intervalEnd->gt($cursor) ? $intervalEnd : $cursor;
        }

        if ($cursor->lt($dayEnd)) {
            $free[] = [$cursor, $dayEnd];
        }

        return $free;
    }
}

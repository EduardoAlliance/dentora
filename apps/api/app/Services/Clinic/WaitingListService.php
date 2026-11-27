<?php

declare(strict_types=1);

namespace App\Services\Clinic;

use App\Models\Appointment;
use App\Models\WaitingListEntry;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class WaitingListService
{
    public function index(string $branchId, ?string $status = null): Collection
    {
        $query = WaitingListEntry::query()
            ->with([
                'patient:id,first_name,last_name,phone',
                'appointment:id,start_at,appointment_type',
                'dentist:id,name',
                'branch:id,name',
            ])
            ->where('branch_id', $branchId);

        if ($status !== null) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', WaitingListEntry::ACTIVE_STATUSES);
        }

        return $query
            ->orderByRaw('FIELD(status, ?, ?, ?, ?)', WaitingListEntry::ACTIVE_STATUSES)
            ->orderByRaw('FIELD(priority, ?, ?, ?, ?)', ['urgent', 'pregnant', 'disability', 'normal'])
            ->orderBy('position')
            ->get();
    }

    public function checkIn(array $data): WaitingListEntry
    {
        $branchId = $data['branch_id'] ?? auth()->user()?->branch_id;

        $this->guardAgainstDuplicate($branchId, $data['patient_id']);

        $entries = WaitingListEntry::where('branch_id', $branchId)
            ->whereIn('status', WaitingListEntry::ACTIVE_STATUSES)
            ->orderByDesc('position');

        $data['branch_id'] = $branchId;
        $data['position'] = (int) $entries->value('position') + 1;
        $data['checked_in_at'] = now();

        $entry = WaitingListEntry::create($data);

        if ($entry->appointment_id !== null) {
            $appointment = Appointment::find($entry->appointment_id);
            $appointment?->update(['checked_in_at' => now()]);
        }

        return $entry;
    }

    public function changeStatus(WaitingListEntry $entry, string $status): WaitingListEntry
    {
        $allowed = WaitingListEntry::TRANSITIONS[$entry->status] ?? [];

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "No se puede pasar la cola de '{$entry->status}' a '{$status}'.",
            ]);
        }

        $entry->status = $status;

        if ($status === WaitingListEntry::STATUS_IN_CHAIR && $entry->called_at === null) {
            $entry->called_at = now();
        }

        if ($status === WaitingListEntry::STATUS_IN_CHAIR && $entry->started_at === null) {
            $entry->started_at = now();
        }

        if ($status === WaitingListEntry::STATUS_COMPLETED) {
            $entry->finished_at = now();
        }

        $entry->save();

        if ($status === WaitingListEntry::STATUS_IN_CHAIR && $entry->appointment_id !== null) {
            Appointment::find($entry->appointment_id)?->update(['status' => Appointment::STATUS_IN_PROGRESS]);
        }

        if ($status === WaitingListEntry::STATUS_COMPLETED && $entry->appointment_id !== null) {
            Appointment::find($entry->appointment_id)?->update([
                'status' => Appointment::STATUS_COMPLETED,
                'checked_in_at' => $entry->checked_in_at ?? now(),
            ]);
        }

        if (! in_array($status, WaitingListEntry::ACTIVE_STATUSES, true)) {
            $this->resequence($entry->branch_id);
        }

        return $entry;
    }

    public function remove(WaitingListEntry $entry): void
    {
        $entry->delete();
        $this->resequence($entry->branch_id);
    }

    public function reorder(string $branchId, array $order): Collection
    {
        $entries = WaitingListEntry::whereIn('id', $order)
            ->where('branch_id', $branchId)
            ->whereIn('status', WaitingListEntry::ACTIVE_STATUSES)
            ->get()
            ->keyBy('id');

        foreach ($order as $position => $id) {
            if (($entry = $entries->get($id)) !== null) {
                // Se mantiene la posición manual del operador; la prioridad
                // sigue imperando al reordenar con la UI.
                $entry->forceFill(['position' => $position + 1])->save();
            }
        }

        return $this->index($branchId);
    }

    private function guardAgainstDuplicate(string $branchId, string $patientId): void
    {
        $exists = WaitingListEntry::where('branch_id', $branchId)
            ->where('patient_id', $patientId)
            ->whereIn('status', WaitingListEntry::ACTIVE_STATUSES)
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'patient_id' => 'El paciente ya está en la cola de esta sucursal.',
            ]);
        }
    }

    private function resequence(string $branchId): void
    {
        $entries = WaitingListEntry::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', WaitingListEntry::ACTIVE_STATUSES)
            ->orderByRaw('FIELD(priority, ?, ?, ?, ?)', ['urgent', 'pregnant', 'disability', 'normal'])
            ->orderBy('position')
            ->get();

        foreach ($entries as $index => $entry) {
            $entry->forceFill(['position' => $index + 1])->save();
        }
    }
}
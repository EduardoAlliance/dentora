<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'appointment_type' => $this->appointment_type,
            'start_at' => $this->start_at?->toISOString(),
            'end_at' => $this->end_at?->toISOString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'cancellation_reason' => $this->cancellation_reason,
            'reminder_sent_at' => $this->reminder_sent_at?->toISOString(),
            'confirmed_at' => $this->confirmed_at?->toISOString(),
            'checked_in_at' => $this->checked_in_at?->toISOString(),
            'visit_note' => $this->whenLoaded('visitNote', fn () => $this->visitNote->patient_id === $this->patient_id ? [
                'id' => $this->visitNote->id,
                'is_locked' => $this->visitNote->is_locked,
            ] : null),
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'name' => $this->patient->full_name,
                'phone' => $this->patient->phone,
            ]),
            'dentist' => $this->whenLoaded('dentist', fn () => [
                'id' => $this->dentist->id,
                'name' => $this->dentist->name,
            ]),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PrescriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'patient_id' => $this->patient_id,
            'dentist_id' => $this->dentist_id,
            'appointment_id' => $this->appointment_id,
            'clinical_note_id' => $this->clinical_note_id,
            'items' => $this->items,
            'notes' => $this->notes,
            'issued_at' => $this->issued_at?->toISOString(),
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'name' => $this->patient->full_name,
            ]),
            'dentist' => $this->whenLoaded('dentist', fn () => [
                'id' => $this->dentist->id,
                'name' => $this->dentist->name,
                'professional_license' => $this->dentist->professional_license,
                'specialty' => $this->dentist->specialty,
            ]),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

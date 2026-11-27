<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClinicalNoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $patient = $this->patient;
        $appointment = $this->appointment;
        $dentist = $this->dentist;
        $template = $this->template;
        $signer = $this->signer;

        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'objective' => $this->objective,
            'assessment' => $this->assessment,
            'plan' => $this->plan,
            'diagnosis' => $this->diagnosis ?? [],
            'procedures_done' => $this->procedures_done ?? [],
            'prescriptions' => $this->prescriptions ?? [],
            'attachments' => $this->attachments ?? [],
            'is_locked' => (bool) $this->is_locked,
            'signed_at' => $this->signed_at?->toISOString(),
            'notes' => $this->notes,
            'patient' => $patient ? [
                'id' => $patient->id,
                'name' => $patient->full_name,
            ] : null,
            'appointment' => $appointment ? [
                'id' => $appointment->id,
                'start_at' => $appointment->start_at?->toISOString(),
                'appointment_type' => $appointment->appointment_type,
            ] : null,
            'dentist' => $dentist ? [
                'id' => $dentist->id,
                'name' => $dentist->name,
            ] : null,
            'template' => $template ? [
                'id' => $template->id,
                'name' => $template->name,
            ] : null,
            'signed_by' => $signer ? [
                'id' => $signer->id,
                'name' => $signer->name,
            ] : null,
            'treatments' => $this->whenLoaded('treatments', fn () => TreatmentResource::collection($this->treatments)),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
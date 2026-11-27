<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TreatmentPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status,
            'currency' => $this->currency,
            'total_estimated_mxn' => $this->total_estimated_mxn,
            'accepted_at' => $this->accepted_at?->toISOString(),
            'accepted_by' => $this->accepted_by,
            'rejected_reason' => $this->rejected_reason,
            'valid_until' => $this->valid_until?->toDateString(),
            'notes' => $this->notes,
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'name' => $this->patient->full_name,
            ]),
            'dentist' => $this->whenLoaded('dentist', fn () => [
                'id' => $this->dentist->id,
                'name' => $this->dentist->name,
            ]),
            'treatments' => TreatmentResource::collection($this->whenLoaded('treatments')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
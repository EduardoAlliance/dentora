<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OdontogramResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $creator = $this->creator;

        return [
            'id' => $this->id,
            'patient_id' => $this->patient_id,
            'version' => $this->version,
            'created_by' => $creator ? [
                'id' => $creator->id,
                'name' => $creator->name,
            ] : null,
            'data' => $this->data ?? [],
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
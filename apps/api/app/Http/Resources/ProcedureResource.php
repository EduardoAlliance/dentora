<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProcedureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'default_price_mxn' => $this->default_price_mxn,
            'category' => $this->category,
            'tooth_status_result' => $this->tooth_status_result,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WhatsAppAccountResource extends JsonResource
{


    public function toArray(Request $request): array
    {
        /** @var \App\Models\WhatsAppAccount $this */
        $branchName = $this->branch_id
            ? optional(Branch::find($this->branch_id))->name
            : null;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'branch_id' => $this->branch_id,
            'branch_name' => $branchName,
            'phone_number' => $this->phone_number,
            'phone_number_id' => $this->phone_number_id,
            'status' => $this->status,
            'last_error' => $this->last_error,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

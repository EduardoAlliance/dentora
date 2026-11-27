<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashClosingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var \App\Models\CashClosing $this */
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'branch_name' => $this->whenLoaded('branch', fn () => $this->branch?->name),
            'closing_date' => $this->closing_date?->toDateString(),
            'totals' => $this->totals,
            'payment_count' => $this->payment_count,
            'payments_detail' => $this->payments_detail,
            'notes' => $this->notes,
            'closed_by' => $this->closed_by,
            'closed_by_name' => $this->whenLoaded('closedBy', fn () => $this->closedBy?->name),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

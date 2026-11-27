<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sku' => $this->sku,
            'category' => $this->category,
            'cost_mxn' => $this->cost_mxn,
            'price_mxn' => $this->price_mxn,
            'stock_quantity' => $this->stock_quantity,
            'min_stock' => $this->min_stock,
            'unit' => $this->unit,
            'location' => $this->location,
            'branch_id' => $this->branch_id,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch->id,
                'name' => $this->branch->name,
            ]),
            'is_active' => $this->is_active,
            'consumable' => $this->consumable,
            'is_low' => $this->isLow(),
            'created_at' => $this->created_at?->toIsoString(),
            'movements' => InventoryMovementResource::collection($this->whenLoaded('movements')),
        ];
    }
}

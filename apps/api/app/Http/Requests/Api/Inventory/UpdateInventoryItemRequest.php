<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Inventory;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInventoryItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:191'],
            'sku' => ['nullable', 'string', 'max:60'],
            'category' => ['nullable', 'string', 'max:60'],
            'cost_mxn' => ['nullable', 'numeric', 'min:0'],
            'price_mxn' => ['nullable', 'numeric', 'min:0'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'min_stock' => ['nullable', 'integer', 'min:0'],
            'unit' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'is_active' => ['nullable', 'boolean'],
            'consumable' => ['nullable', 'boolean'],
        ];
    }
}

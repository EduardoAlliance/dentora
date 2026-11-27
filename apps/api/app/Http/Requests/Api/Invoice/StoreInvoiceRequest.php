<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Invoice;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FormRequest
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
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'serie' => ['nullable', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/'],
            'status' => ['nullable', Rule::in(['draft', 'issued'])],
            'due_at' => ['nullable', 'date'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'treatment_ids' => ['nullable', 'array', 'min:1'],
            'treatment_ids.*' => ['uuid'],
            'items' => ['required_without:treatment_ids', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Treatment;

use Illuminate\Foundation\Http\FormRequest;

class StoreTreatmentRequest extends FormRequest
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
            'clinical_note_id' => ['nullable', 'uuid'],
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'procedure_id' => ['nullable', 'uuid', 'exists:procedures,id'],
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'plan_item_id' => ['sometimes', 'required', 'uuid'],
            'name' => ['required_without:plan_item_id', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'tooth_number' => ['nullable', 'string', 'max:2'],
            'surface' => ['nullable', 'string', 'max:20'],
            'price_mxn' => ['nullable', 'numeric', 'min:0'],
            'performed_at' => ['nullable', 'date'],
            'consumptions' => ['nullable', 'array'],
            'consumptions.*.inventory_item_id' => ['required', 'uuid', 'exists:inventory_items,id'],
            'consumptions.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'consumptions.*.unit' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Treatment;

use Illuminate\Foundation\Http\FormRequest;

class StoreTreatmentBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'operation_id' => ['required', 'uuid'],
            'patient_id' => ['required', 'uuid'],
            'clinical_note_id' => ['nullable', 'uuid'],
            'dentist_id' => ['nullable', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
            'inventory_shortage_reason' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:client_id,procedure_id,plan_item_id,name,description,tooth_number,surface,price_mxn,performed_at,consumptions'],
            'items.*.client_id' => ['required', 'string', 'max:80', 'distinct:strict'],
            'items.*.procedure_id' => ['nullable', 'uuid'],
            'items.*.plan_item_id' => ['sometimes', 'required', 'uuid', 'distinct'],
            'items.*.name' => ['required_without_all:items.*.plan_item_id,items.*.procedure_id', 'nullable', 'string', 'max:191'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.tooth_number' => ['nullable', 'string', 'max:2'],
            'items.*.surface' => ['nullable', 'string', 'max:20'],
            'items.*.price_mxn' => ['nullable', 'numeric', 'min:0'],
            'items.*.performed_at' => ['nullable', 'date'],
            'items.*.consumptions' => ['nullable', 'array', 'list', 'max:50'],
            'items.*.consumptions.*' => ['required', 'array:inventory_item_id,quantity,unit'],
            'items.*.consumptions.*.inventory_item_id' => ['required', 'uuid'],
            'items.*.consumptions.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'items.*.consumptions.*.unit' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\TreatmentPlan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTreatmentPlanRequest extends FormRequest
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
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'currency' => ['nullable', 'string', 'size:3'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'treatments' => ['required', 'array', 'min:1'],
            'treatments.*.procedure_id' => ['nullable', 'uuid', 'exists:procedures,id'],
            'treatments.*.name' => ['required', 'string', 'max:191'],
            'treatments.*.description' => ['nullable', 'string'],
            'treatments.*.tooth_number' => ['nullable', 'string', 'max:2'],
            'treatments.*.surface' => ['nullable', 'string', 'max:20'],
            'treatments.*.price_mxn' => ['required', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['draft', 'proposed'])],
        ];
    }
}
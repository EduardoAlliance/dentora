<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Odontogram;

use Illuminate\Foundation\Http\FormRequest;

class StoreOdontogramRequest extends FormRequest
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
            'data' => ['required', 'array'],
            'data.teeth' => ['nullable', 'array'],
            'data.periodontal' => ['nullable', 'array'],
            'data.annotations' => ['nullable', 'array'],
            'data.metadata' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
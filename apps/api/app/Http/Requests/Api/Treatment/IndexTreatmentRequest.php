<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Treatment;

use Illuminate\Foundation\Http\FormRequest;

class IndexTreatmentRequest extends FormRequest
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
            'uninvoiced' => ['nullable', 'boolean'],
        ];
    }
}

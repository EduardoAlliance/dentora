<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ClinicalNote;

use Illuminate\Foundation\Http\FormRequest;

class IndexClinicalNoteRequest extends FormRequest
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
            'patient_id' => ['nullable', 'uuid', 'exists:patients,id'],
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'is_locked' => ['nullable', 'boolean'],
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Prescription;

use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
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
            'dentist_id' => ['required', 'uuid', 'exists:users,id'],
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'clinical_note_id' => ['nullable', 'uuid', 'exists:clinical_notes,id'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.drug' => ['required', 'string', 'max:255'],
            'items.*.dose' => ['required', 'string', 'max:255'],
            'items.*.frequency' => ['required', 'string', 'max:255'],
            'items.*.duration' => ['required', 'string', 'max:255'],
            'items.*.instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

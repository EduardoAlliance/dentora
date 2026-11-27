<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Prescription;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePrescriptionRequest extends FormRequest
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
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'clinical_note_id' => ['nullable', 'uuid', 'exists:clinical_notes,id'],
            'notes' => ['nullable', 'string'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.drug' => ['required_with:items', 'string', 'max:255'],
            'items.*.dose' => ['required_with:items', 'string', 'max:255'],
            'items.*.frequency' => ['required_with:items', 'string', 'max:255'],
            'items.*.duration' => ['required_with:items', 'string', 'max:255'],
            'items.*.instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

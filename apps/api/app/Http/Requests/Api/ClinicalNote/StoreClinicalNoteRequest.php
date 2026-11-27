<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ClinicalNote;

use Illuminate\Foundation\Http\FormRequest;

class StoreClinicalNoteRequest extends FormRequest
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
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'template_id' => ['nullable', 'uuid', 'exists:clinical_note_templates,id'],
            'subject' => ['required', 'string', 'max:2000'],
            'objective' => ['nullable', 'string', 'max:10000'],
            'assessment' => ['nullable', 'string', 'max:10000'],
            'plan' => ['nullable', 'string', 'max:10000'],
            'diagnosis' => ['nullable', 'array'],
            'diagnosis.*.code' => ['nullable', 'string', 'max:20'],
            'diagnosis.*.label' => ['nullable', 'string', 'max:255'],
            'procedures_done' => ['nullable', 'array'],
            'procedures_done.*' => ['array'],
            'treatments' => ['nullable', 'array'],
            'treatments.*.id' => ['nullable', 'uuid'],
            'treatments.*.procedure_id' => ['nullable', 'uuid', 'exists:procedures,id'],
            'treatments.*.name' => ['required', 'string', 'max:191'],
            'treatments.*.description' => ['nullable', 'string'],
            'treatments.*.tooth_number' => ['nullable', 'string', 'max:2'],
            'treatments.*.surface' => ['nullable', 'string', 'max:20'],
            'treatments.*.price_mxn' => ['nullable', 'numeric', 'min:0'],
            'treatments.*.performed_at' => ['nullable', 'date'],
            'prescriptions' => ['nullable', 'array'],
            'prescriptions.*.medication' => ['nullable', 'string', 'max:255'],
            'prescriptions.*.dose' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.frequency' => ['nullable', 'string', 'max:100'],
            'prescriptions.*.days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
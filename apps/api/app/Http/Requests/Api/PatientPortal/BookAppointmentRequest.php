<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reserva de cita desde el portal del paciente.
 * `patient_id` se ignora y se fuerza al paciente vinculado al usuario.
 */
class BookAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPatient();
    }

    public function rules(): array
    {
        return [
            'dentist_id' => ['required', 'string', 'exists:users,id'],
            'appointment_type' => ['nullable', 'string', 'max:120'],
            'start_at' => ['required', 'date', 'after:now'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

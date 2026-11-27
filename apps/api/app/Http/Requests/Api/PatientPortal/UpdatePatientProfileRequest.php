<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\PatientPortal;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Datos personales básicos que el paciente puede editar desde el portal.
 * Nunca expone campos clínicos ni financieros.
 */
class UpdatePatientProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isPatient();
    }

    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:120'],
            'last_name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:12'],
            'occupation' => ['nullable', 'string', 'max:120'],
            'emergency_contact_name' => ['nullable', 'string', 'max:160'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}

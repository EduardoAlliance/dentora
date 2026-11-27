<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Appointment;

class UpdateAppointmentRequest extends StoreAppointmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
        ]);
    }
}
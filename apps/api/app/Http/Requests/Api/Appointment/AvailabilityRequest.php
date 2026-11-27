<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Appointment;

use Illuminate\Foundation\Http\FormRequest;

class AvailabilityRequest extends FormRequest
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
            'dentist_id' => ['required', 'uuid', 'exists:users,id'],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'tz_offset_minutes' => ['nullable', 'integer', 'between:-840,840'],
            'duration' => ['nullable', 'integer', 'between:5,480'],
        ];
    }
}
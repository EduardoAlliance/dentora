<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Appointment;

use App\Models\Appointment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAppointmentRequest extends FormRequest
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
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in([
                Appointment::STATUS_SCHEDULED,
                Appointment::STATUS_CONFIRMED,
                Appointment::STATUS_IN_PROGRESS,
                Appointment::STATUS_COMPLETED,
                Appointment::STATUS_CANCELLED,
                Appointment::STATUS_NO_SHOW,
            ])],
            'patient_id' => ['nullable', 'uuid', 'exists:patients,id'],
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function range(): array
    {
        $from = $this->date('from') ?? now();

        return [
            $from->startOfDay(),
            $this->date('to')?->endOfDay() ?? $from->copy()->addMonth()->endOfDay(),
        ];
    }
}
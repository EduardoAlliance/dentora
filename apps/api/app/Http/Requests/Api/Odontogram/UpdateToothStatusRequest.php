<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Odontogram;

use App\Models\Odontogram;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateToothStatusRequest extends FormRequest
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
            'tooth_number' => ['required', 'string', 'max:2'],
            'global_status' => ['required', 'string', Rule::in(Odontogram::TOOTH_STATUSES)],
            'notes' => ['nullable', 'string'],
        ];
    }
}

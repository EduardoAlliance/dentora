<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Odontogram;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePeriodontalRequest extends FormRequest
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
            'teeth' => ['required', 'array', 'min:1'],
            'teeth.*.number' => ['required', 'string', 'max:2'],
            'teeth.*.pocket_depths' => ['nullable', 'array', 'max:6'],
            'teeth.*.pocket_depths.*' => ['integer', 'min:0', 'max:12'],
            'teeth.*.bleeding' => ['nullable', 'array', 'max:6'],
            'teeth.*.bleeding.*' => ['boolean'],
            'teeth.*.mobility' => ['nullable', 'integer', 'min:0', 'max:3'],
        ];
    }
}

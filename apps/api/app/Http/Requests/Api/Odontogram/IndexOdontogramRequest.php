<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Odontogram;

use Illuminate\Foundation\Http\FormRequest;

class IndexOdontogramRequest extends FormRequest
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
            'patient_id' => ['nullable', 'uuid', 'exists:patients,id'],
        ];
    }
}
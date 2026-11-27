<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Patient;

use Illuminate\Foundation\Http\FormRequest;

class IndexPatientRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'gender' => ['nullable', 'in:M,F,X'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'sort' => ['nullable', 'in:name,last_name,email,phone,created_at'],
            'sort_dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ];
    }
}
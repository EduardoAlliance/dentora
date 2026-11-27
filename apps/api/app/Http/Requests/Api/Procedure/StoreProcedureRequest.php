<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Procedure;

use App\Models\Odontogram;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProcedureRequest extends FormRequest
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
            'code' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'default_price_mxn' => ['required', 'numeric', 'min:0'],
            'category' => ['nullable', 'string', 'max:50'],
            'tooth_status_result' => [
                'nullable',
                'string',
                Rule::in(Odontogram::RESULT_STATUSES),
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
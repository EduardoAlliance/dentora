<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\CashClosing;

use Illuminate\Foundation\Http\FormRequest;

class StoreCashClosingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'closing_date' => ['required', 'date', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

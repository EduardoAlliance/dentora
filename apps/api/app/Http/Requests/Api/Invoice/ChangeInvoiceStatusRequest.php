<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Invoice;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeInvoiceStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in(['issued', 'cancelled'])],
            'cancellation_reason' => ['nullable', 'string', 'max:1000', 'required_if:status,cancelled'],
        ];
    }
}
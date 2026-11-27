<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Invoice;

class UpdateInvoiceRequest extends StoreInvoiceRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['patient_id'] = ['required', 'uuid', 'exists:patients,id'];
        $rules['items'] = ['nullable', 'array', 'min:1'];

        return $rules;
    }
}
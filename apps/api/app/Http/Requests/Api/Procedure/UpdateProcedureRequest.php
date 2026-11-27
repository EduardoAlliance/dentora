<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Procedure;

class UpdateProcedureRequest extends StoreProcedureRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['sometimes', 'required', 'string', 'max:191'];
        $rules['default_price_mxn'] = ['sometimes', 'required', 'numeric', 'min:0'];

        return $rules;
    }
}
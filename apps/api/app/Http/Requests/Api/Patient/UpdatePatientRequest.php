<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Patient;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdatePatientRequest extends StorePatientRequest
{
    protected function uniqueRule(string $field): Unique
    {
        return Rule::unique('patients', $field)
            ->whereNull('deleted_at')
            ->ignore($this->route('patient'));
    }
}
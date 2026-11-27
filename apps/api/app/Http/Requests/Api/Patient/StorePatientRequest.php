<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Patient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StorePatientRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'first_name' => ['required', 'string', 'max:191'],
            'last_name' => ['required', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191', $this->uniqueRule('email')],
            'phone' => ['nullable', 'string', 'max:15', 'regex:/^[0-9+\-\s()]{7,15}$/'],
            'curp' => ['nullable', 'string', 'max:18', 'regex:/^[A-Z]{4}[0-9]{6}[HM][A-Z]{2}[A-Z]{3}[A-Z0-9][0-9]$/', $this->uniqueRule('curp')],
            'rfc' => ['nullable', 'string', 'max:13', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'in:M,F,X'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'digits:5'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'emergency_contact_name' => ['nullable', 'string', 'max:191'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:15', 'regex:/^[0-9+\-\s()]{7,15}$/'],
            'medical_conditions' => ['nullable', 'array'],
            'medical_conditions.*' => ['array'],
            'allergies' => ['nullable', 'array'],
            'allergies.*' => ['array'],
            'medications' => ['nullable', 'array'],
            'medications.*' => ['array'],
            'notes' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:50'],
            'status' => ['nullable', 'in:active,inactive'],
            'last_visit_at' => ['nullable', 'date'],
        ];
    }

    protected function uniqueRule(string $field): Unique
    {
        return Rule::unique('patients', $field)->whereNull('deleted_at');
    }
}
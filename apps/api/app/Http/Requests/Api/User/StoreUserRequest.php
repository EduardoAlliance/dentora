<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\User;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public static function roleList(): array
    {
        return ['clinic_admin', 'dentist', 'receptionist', 'assistant', 'accountant'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in(self::roleList())],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'professional_license' => ['nullable', 'string', 'max:100'],
            'specialty' => ['nullable', 'string', 'max:191'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}

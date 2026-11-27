<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTenantRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{2,3}$/'],
            'plan_id' => ['required', 'exists:plans,id'],
            'package_id' => ['sometimes', 'nullable', 'exists:packages,id'],
            'status' => ['required', 'in:active,suspended'],
            'settings.timezone' => ['sometimes', 'string', 'timezone'],
        ];
    }
}
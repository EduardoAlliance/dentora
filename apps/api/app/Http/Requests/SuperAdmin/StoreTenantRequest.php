<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;

class StoreTenantRequest extends FormRequest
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
        $suffix = preg_quote(config('tenancy.domain_suffix'), '/');

        return [
            'name' => ['required', 'string', 'max:255'],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{2,3}$/'],
            'domain' => [
                'required',
                'string',
                "regex:/\A(?!(?:api|central|www)\.)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.{$suffix}\z/",
                'not_in:'.implode(',', [...config('tenancy.central_domains'), config('tenancy.internal_api_host')]),
                'unique:domains,domain',
            ],
            'plan_id' => ['required', 'exists:plans,id'],
            'package_id' => ['sometimes', 'nullable', 'exists:packages,id'],
            'settings.timezone' => ['sometimes', 'string', 'timezone'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email'],
            'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}

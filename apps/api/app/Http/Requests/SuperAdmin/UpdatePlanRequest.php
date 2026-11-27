<?php

declare(strict_types=1);

namespace App\Http\Requests\SuperAdmin;

use App\Services\SuperAdmin\PlanService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends FormRequest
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
            'slug' => ['required', 'alpha_dash', Rule::unique('plans', 'slug')->ignore($this->route('plan'))],
            'price_mxn' => ['required', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'limits.max_branches' => ['nullable', 'integer', 'min:0'],
            'limits.max_users' => ['nullable', 'integer', 'min:0'],
            'limits.max_patients' => ['nullable', 'integer', 'min:0'],
            'limits.features' => ['nullable', 'array'],
            'limits.features.*' => [Rule::in(PlanService::FEATURES)],
        ];
    }
}
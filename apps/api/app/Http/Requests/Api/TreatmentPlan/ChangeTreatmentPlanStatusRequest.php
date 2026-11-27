<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\TreatmentPlan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeTreatmentPlanStatusRequest extends FormRequest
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
            'status' => ['required', Rule::in(['proposed', 'accepted', 'rejected', 'completed'])],
        ];
    }
}
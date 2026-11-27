<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ClinicalNoteTemplate;

use Illuminate\Foundation\Http\FormRequest;

class StoreClinicalNoteTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:191'],
            'specialty' => ['nullable', 'string', 'max:191'],
            'content' => ['nullable', 'array'],
            'content.subject' => ['nullable', 'string'],
            'content.objective' => ['nullable', 'string'],
            'content.assessment' => ['nullable', 'string'],
            'content.plan' => ['nullable', 'string'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
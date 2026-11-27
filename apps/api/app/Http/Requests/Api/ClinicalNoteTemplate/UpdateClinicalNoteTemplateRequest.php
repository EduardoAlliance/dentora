<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ClinicalNoteTemplate;

class UpdateClinicalNoteTemplateRequest extends StoreClinicalNoteTemplateRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['sometimes', 'required', 'string', 'max:191'];

        return $rules;
    }
}
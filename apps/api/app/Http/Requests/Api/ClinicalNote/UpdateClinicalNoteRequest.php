<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ClinicalNote;

class UpdateClinicalNoteRequest extends StoreClinicalNoteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['patient_id']);

        return $rules;
    }
}

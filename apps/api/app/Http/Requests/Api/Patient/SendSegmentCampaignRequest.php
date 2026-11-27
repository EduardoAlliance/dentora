<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Patient;

use Illuminate\Foundation\Http\FormRequest;

class SendSegmentCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', 'in:whatsapp,email'],
            'message' => ['required', 'string', 'max:4096'],
        ];
    }
}

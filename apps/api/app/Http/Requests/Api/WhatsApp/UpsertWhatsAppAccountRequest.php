<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\WhatsApp;

use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertWhatsAppAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $accountId = $this->route('whatsapp_account');

        return [
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'phone_number' => [
                'required',
                'string',
                'max:30',
                Rule::unique(WhatsAppAccount::class, 'phone_number')->ignore($accountId),
            ],
            'phone_number_id' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique(WhatsAppAccount::class, 'phone_number_id')->ignore($accountId),
            ],
            'access_token' => ['nullable', 'string', 'max:512'],
            'waba_id' => ['nullable', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}

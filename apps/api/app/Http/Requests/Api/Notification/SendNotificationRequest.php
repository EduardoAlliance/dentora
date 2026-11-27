<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Notification;

use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendNotificationRequest extends FormRequest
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
        $recipientRule = $this->input('recipient_type') === 'patient'
            ? ['required', 'uuid', Rule::exists('patients', 'id')]
            : ['required', 'uuid', Rule::exists('users', 'id')];

        return [
            'recipient_type' => ['required', Rule::in(['user', 'patient'])],
            'recipient_id' => $recipientRule,
            'channel' => ['required', Rule::in(NotificationTemplate::CHANNELS)],
            'template_id' => ['nullable', 'uuid', Rule::exists('notification_templates', 'id')],
            'subject' => ['nullable', 'string', 'max:191'],
            'body' => ['required_without:template_id', 'nullable', 'string'],
            'variables' => ['nullable', 'array'],
            'create_in_app' => ['nullable', 'boolean'],
            'in_app_title' => ['nullable', 'string', 'max:191'],
        ];
    }
}
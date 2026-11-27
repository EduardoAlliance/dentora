<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\NotificationTemplate;

use App\Models\NotificationTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreNotificationTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:191', $this->uniqueRule()],
            'channel' => ['required', Rule::in(NotificationTemplate::CHANNELS)],
            'subject' => ['nullable', 'string', 'max:191'],
            'body' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function uniqueRule(): Unique
    {
        return Rule::unique('notification_templates', 'name')
            ->where('channel', $this->input('channel'))
            ->whereNull('deleted_at');
    }
}
<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\NotificationTemplate;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateNotificationTemplateRequest extends StoreNotificationTemplateRequest
{
    protected function uniqueRule(): Unique
    {
        return Rule::unique('notification_templates', 'name')
            ->where('channel', $this->input('channel'))
            ->whereNull('deleted_at')
            ->ignore($this->route('template'));
    }
}
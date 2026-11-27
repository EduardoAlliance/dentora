<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\ScheduleBlock;

class UpdateScheduleBlockRequest extends StoreScheduleBlockRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['user_id'] = ['nullable', 'uuid', 'exists:users,id'];

        return $rules;
    }
}
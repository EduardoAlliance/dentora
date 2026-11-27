<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Schedule;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateScheduleRequest extends StoreScheduleRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['user_id'] = ['nullable', 'uuid', 'exists:users,id'];
        $rules['day_of_week'] = ['required', 'integer', 'between:0,6', $this->uniqueDayRule()];

        return $rules;
    }

    protected function uniqueDayRule(): Unique
    {
        return Rule::unique('schedules', 'day_of_week')
            ->whereNull('deleted_at')
            ->where('user_id', $this->validated('user_id') ?? $this->route('schedule')->user_id)
            ->ignore($this->route('schedule'));
    }
}
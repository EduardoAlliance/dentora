<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Schedule;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreScheduleRequest extends FormRequest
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
            'user_id' => ['required', 'uuid', 'exists:users,id'],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'break_start' => ['nullable', 'date_format:H:i'],
            'break_end' => ['nullable', 'date_format:H:i', 'after:break_start'],
            'is_working_day' => ['nullable', 'boolean'],
        ];
    }

    public function uniqueDayRule(): Unique
    {
        return Rule::unique('schedules', 'day_of_week')
            ->whereNull('deleted_at')
            ->where('user_id', $this->validated('user_id'));
    }
}
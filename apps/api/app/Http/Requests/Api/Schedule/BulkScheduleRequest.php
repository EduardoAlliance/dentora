<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Schedule;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reemplaza la semana completa del horario de un dentista.
 * Se envían solo los días laborables; los días no incluidos se eliminan.
 */
class BulkScheduleRequest extends FormRequest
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
            'days' => ['required', 'array'],
            'days.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'days.*.start_time' => ['required', 'date_format:H:i'],
            'days.*.end_time' => ['required', 'date_format:H:i', 'after:days.*.start_time'],
            'days.*.break_start' => ['nullable', 'date_format:H:i'],
            'days.*.break_end' => ['nullable', 'date_format:H:i', 'after:days.*.break_start'],
            'days.*.is_working_day' => ['nullable', 'boolean'],
        ];
    }
}
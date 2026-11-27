<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\WaitingList;

use App\Models\WaitingListEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWaitingEntryRequest extends FormRequest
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
            'patient_id' => ['required', 'uuid', 'exists:patients,id'],
            'appointment_id' => ['nullable', 'uuid', 'exists:appointments,id'],
            'dentist_id' => ['nullable', 'uuid', 'exists:users,id'],
            'branch_id' => ['nullable', 'uuid', 'exists:branches,id'],
            'priority' => ['nullable', Rule::in(array_keys(WaitingListEntry::PRIORITY_RANK))],
            'estimated_wait_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
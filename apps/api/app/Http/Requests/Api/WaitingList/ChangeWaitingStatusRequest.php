<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\WaitingList;

use App\Models\WaitingListEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeWaitingStatusRequest extends FormRequest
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
        $allowed = collect(WaitingListEntry::TRANSITIONS)
            ->flatMap(fn (array $targets) => $targets)
            ->unique()
            ->values();

        return [
            'status' => ['required', Rule::in($allowed)],
        ];
    }
}
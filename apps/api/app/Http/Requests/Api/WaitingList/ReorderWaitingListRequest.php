<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\WaitingList;

use Illuminate\Foundation\Http\FormRequest;

class ReorderWaitingListRequest extends FormRequest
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
            'branch_id' => ['required', 'uuid', 'exists:branches,id'],
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['uuid'],
        ];
    }
}
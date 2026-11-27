<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var \App\Models\ConversationMessage $this */
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'body' => $this->body,
            'status' => $this->status,
            'external_message_id' => $this->external_message_id,
            'created_at' => $this->created_at,
        ];
    }
}

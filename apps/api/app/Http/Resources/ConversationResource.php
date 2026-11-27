<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var \App\Models\Conversation $this */
        return [
            'id' => $this->id,
            'channel' => $this->channel,
            'contact_phone' => $this->contact_phone,
            'external_contact_id' => $this->external_contact_id,
            'patient_id' => $this->patient_id,
            'patient_name' => $this->whenLoaded('patient', fn () => trim(($this->patient->first_name ?? '').' '.($this->patient->last_name ?? ''))) ?: null,
            'state' => $this->state,
            'context' => $this->context,
            'last_message_at' => $this->last_message_at,
            'unread_count' => $this->whenCounted('messages', fn () => $this->messages_count) ?? 0,
            'messages' => ConversationMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}

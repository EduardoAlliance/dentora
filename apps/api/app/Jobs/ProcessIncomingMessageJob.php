<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\IncomingMessage;
use App\Models\Patient;
use App\Models\Tenant;
use App\Services\Messaging\ConversationEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessIncomingMessageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $incomingMessageId,
        public ?string $tenantId = null,
    ) {
    }

    public function handle(): void
    {
        $previous = tenancy()->tenant;
        $tenant = $this->tenantId === null ? $previous : Tenant::find($this->tenantId);

        if (! $tenant || ! $tenant->isActive()) {
            return;
        }

        $switch = $previous?->getTenantKey() !== $tenant->getTenantKey();

        try {
            if ($switch) {
                tenancy()->initialize($tenant);
            }

            $this->processMessage();
        } finally {
            if ($switch) {
                tenancy()->end();
                if ($previous) {
                    tenancy()->initialize($previous);
                }
            }
        }
    }

    private function processMessage(): void
    {
        $incoming = IncomingMessage::find($this->incomingMessageId);
        if (! $incoming || $incoming->status === IncomingMessage::STATUS_PROCESSED) {
            return;
        }

        $phone = $incoming->from_phone;

        $conversation = Conversation::query()
            ->where('contact_phone', $phone)
            ->whereNull('deleted_at')
            ->latest()
            ->first();

        if (! $conversation) {
            $conversation = Conversation::create([
                'channel' => $incoming->channel,
                'contact_phone' => $phone,
                'external_contact_id' => $incoming->external_message_id,
                'patient_id' => $this->matchPatient($phone)?->id,
                'state' => Conversation::STATE_BOT,
                'context' => ['flow' => null],
            ]);
        }

        ConversationMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'body' => $incoming->body,
            'status' => ConversationMessage::STATUS_RECEIVED,
            'external_message_id' => $incoming->external_message_id,
        ]);

        $conversation->last_message_at = now();
        $conversation->save();

        if ($conversation->state === Conversation::STATE_BOT) {
            /** @var ConversationEngine $engine */
            $engine = app(ConversationEngine::class);
            $engine->handle($conversation, (string) $incoming->body);
        }

        $incoming->update([
            'status' => IncomingMessage::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);
    }

    private function matchPatient(?string $phone): ?Patient
    {
        if (! $phone) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone);
        $last10 = substr($digits, -10);
        if (empty($last10)) {
            return null;
        }

        return Patient::query()
            ->where('phone', 'like', "%{$last10}")
            ->first();
    }
}

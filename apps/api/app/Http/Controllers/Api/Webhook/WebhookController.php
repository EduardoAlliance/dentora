<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhook;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingMessageJob;
use App\Models\IncomingMessage;
use App\Models\Tenant;
use App\Services\Messaging\WhatsAppAccountResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stancl\Tenancy\Tenancy;

class WebhookController extends Controller
{
    /**
     * Inbound webhook for messaging providers (WhatsApp/SMS).
     * - GET: Meta webhook subscription verification handshake (global verify token).
     * - POST: stores the raw payload idempotently and dispatches a job.
     * - Always returns 200 fast so providers do not retry aggressively.
     *
     * A single shared Meta Cloud app posts here on the central domain; the tenant
     * is resolved from the inbound phone_number_id and tenancy is initialized
     * before persisting the message in the correct tenant database.
     */
    public function handle(Request $request, string $channel): Response
    {
        if ($request->isMethod('get')) {
            return $this->verify($request);
        }

        return $this->receive($request, $channel);
    }

    private function verify(Request $request): Response
    {
       
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $token = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        $expected = config('services.meta.verify_token');

        if ($mode === 'subscribe' && $token !== null && $token === $expected) {
            return response($challenge ?? '', 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    private function receive(Request $request, string $channel): JsonResponse
    {       
        $payload = $request->all();

        // Meta Cloud API payload wraps messages under entry[].changes[].value.
        if (isset($payload['entry'])) {
            $this->receiveMeta($payload);

            return response()->json(['ok' => true], 200);
        }

        // Fallback generic payload (manual tests / other providers).
        $expected = config('services.messaging.webhook_secret');
        $provided = $request->header('X-Messaging-Secret');
        if ($expected !== null && $provided !== $expected) {
            return response()->json(['ok' => false, 'reason' => 'unauthorized'], 200);
        }

        if (! in_array($channel, ['whatsapp', 'sms'], true)) {
            return response()->json(['ok' => false, 'reason' => 'unknown_channel'], 200);
        }

        $externalId = $payload['id'] ?? $payload['message_id'] ?? $payload['external_id'] ?? null;

        $message = IncomingMessage::query()
            ->whereNotNull('external_message_id')
            ->where('external_message_id', $externalId)
            ->first();

        if (! $message) {
            $message = IncomingMessage::create([
                'channel' => $channel,
                'external_message_id' => $externalId,
                'from_phone' => $payload['from'] ?? $payload['from_phone'] ?? null,
                'profile_name' => $payload['profile']['name'] ?? $payload['profile_name'] ?? null,
                'body' => $payload['text']['body'] ?? $payload['body'] ?? null,
                'payload' => $payload,
                'received_at' => now(),
                'status' => IncomingMessage::STATUS_RECEIVED,
            ]);

            ProcessIncomingMessageJob::dispatch($message->id, null);
        }

        return response()->json(['ok' => true], 200);
    }

    private function receiveMeta(array $payload): void
    {
        /** @var WhatsAppAccountResolver $resolver */
        $resolver = app(WhatsAppAccountResolver::class);

        logger()->info('WA inbound webhook received', [
            'entry_count' => count($payload['entry'] ?? []),
            'first_phone_number_id' => $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? null,
        ]);

        foreach ($payload['entry'] as $entry) {
        foreach ($entry['changes'] ?? [] as $change) {
            $value = $change['value'] ?? [];
            $field = $change['field'] ?? null;

            // Embedded Signup onboarding event: a number was added to a WABA.
            if ($field === 'waba_webhook') {
                $pnId = $value['phone_number_id'] ?? null;
                $wabaId = $value['waba_id'] ?? null;
                if ($pnId) {
                    $onboarded = $resolver->resolveByPhoneNumberId($pnId);
                    if ($onboarded) {
                        $onboarded->update(['waba_id' => $wabaId ?? $onboarded->waba_id]);
                        logger()->info('WA onboarding: account linked to WABA', [
                            'phone_number_id' => $pnId,
                            'waba_id' => $wabaId,
                            'tenant_id' => $onboarded->tenant_id,
                        ]);
                    } else {
                        logger()->warning('WA onboarding: no account for phone_number_id', [
                            'phone_number_id' => $pnId,
                        ]);
                    }
                }
                continue;
            }

            $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

                // Route the message to the right tenant via the registered number.
                $account = $phoneNumberId ? $resolver->resolveByPhoneNumberId($phoneNumberId) : null;
                if (! $account || ! $account->tenant_id) {
                    logger()->warning('WA inbound: no tenant for phone_number_id', [
                        'phone_number_id' => $phoneNumberId,
                    ]);
                    // Unrouted number: nothing to do (not registered to any tenant).
                    continue;
                }

                $tenant = Tenant::find($account->tenant_id);
                if (! $tenant || ! $tenant->isActive()) {
                    continue;
                }

                tenancy()->initialize($tenant);

                foreach ($value['messages'] ?? [] as $msg) {
                    $externalId = $msg['id'] ?? null;
                    $from = $msg['from'] ?? null;
                    $profileName = $value['contacts'][0]['profile']['name']
                        ?? $msg['profile']['name']
                        ?? null;
                    $body = $msg['text']['body']
                        ?? $msg['button']['text']
                        ?? $msg['interactive']['button_reply']['title']
                        ?? null;

                    logger()->info('WA inbound message', [
                        'phone_number_id' => $phoneNumberId,
                        'tenant_id' => $account->tenant_id ?? null,
                        'from' => $from,
                        'profile_name' => $profileName,
                        'body' => $body,
                        'external_id' => $externalId,
                    ]);

                    $existing = IncomingMessage::query()
                        ->whereNotNull('external_message_id')
                        ->where('external_message_id', $externalId)
                        ->first();

                    if ($existing) {
                        continue;
                    }

                    $message = IncomingMessage::create([
                        'tenant_id' => $account->tenant_id,
                        'channel' => 'whatsapp',
                        'external_message_id' => $externalId,
                        'from_phone' => $from,
                        'profile_name' => $profileName,
                        'body' => $body,
                        'payload' => $msg,
                        'received_at' => now(),
                        'status' => IncomingMessage::STATUS_RECEIVED,
                    ]);

                    ProcessIncomingMessageJob::dispatch($message->id, $account->tenant_id);
                }

                tenancy()->end();
            }
        }
    }
}

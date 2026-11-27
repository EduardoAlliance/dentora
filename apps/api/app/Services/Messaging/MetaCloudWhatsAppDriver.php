<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Contracts\Messaging\ChannelDriver;
use App\Contracts\Messaging\DriverResult;
use App\Contracts\Messaging\MessagingMessage;
use Illuminate\Support\Facades\Http;

class MetaCloudWhatsAppDriver implements ChannelDriver
{
    public function __construct(
        private readonly string $accessToken,
        private readonly string $phoneNumberId,
        private readonly string $graphVersion = 'v19.0',
    ) {
    }

    public function send(MessagingMessage $message): DriverResult
    {
        if (empty($this->accessToken) || empty($this->phoneNumberId)) {
            return new DriverResult(false, null, 'Falta access_token o phone_number_id.', []);
        }

        $payload = $this->buildPayload($message);
        if ($payload === null) {
            return new DriverResult(false, null, 'Mensaje inválido para WhatsApp.', []);
        }

        try {
            $response = Http::withToken($this->accessToken)
                ->post("https://graph.facebook.com/{$this->graphVersion}/{$this->phoneNumberId}/messages", $payload);

            if ($response->failed()) {
                return new DriverResult(
                    false,
                    null,
                    'Meta API error: '.$response->body(),
                    ['status' => $response->status()],
                );
            }

            $data = $response->json();
            $providerMessageId = $data['messages'][0]['id'] ?? null;

            return new DriverResult(true, $providerMessageId, null, [
                'channel' => 'whatsapp',
                'provider' => 'meta_cloud',
                'provider_message_id' => $providerMessageId,
            ]);
        } catch (\Throwable $e) {
            return new DriverResult(false, null, $e->getMessage(), []);
        }
    }

    private function buildPayload(MessagingMessage $message): ?array
    {
        $template = $message->meta['template'] ?? null;

        if (is_array($template) && ! empty($template['name'])) {
            return [
                'messaging_product' => 'whatsapp',
                'to' => $message->to,
                'type' => 'template',
                'template' => [
                    'name' => $template['name'],
                    'language' => $template['language'] ?? ['code' => 'es_MX'],
                    'components' => $template['components'] ?? [],
                ],
            ];
        }

        if (empty($message->body)) {
            return null;
        }

        return [
            'messaging_product' => 'whatsapp',
            'to' => $message->to,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $message->body,
            ],
        ];
    }
}

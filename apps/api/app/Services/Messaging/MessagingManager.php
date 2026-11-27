<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Contracts\Messaging\ChannelDriver;
use Illuminate\Support\Facades\Config;

class MessagingManager
{
    public function __construct(private readonly WhatsAppAccountResolver $resolver)
    {
    }

    public function driver(string $channel): ChannelDriver
    {
        $type = Config::get("services.messaging.drivers.$channel", 'stub');

        return match ($channel) {
            'email' => new EmailDriver(),
            'sms' => $this->stubOrFuture($type, new SmsDriver()),
            'whatsapp' => $this->stubOrFuture($type, new WhatsAppDriver()),
            default => throw new \InvalidArgumentException("Canal de mensajería no soportado: {$channel}"),
        };
    }

    /**
     * Resolve the driver for an actual outgoing message. For WhatsApp this
     * returns the real Meta Cloud driver when a connected account exists for the
     * recipient's branch/tenant; otherwise it falls back to the stub so the
     * system keeps working without credentials.
     */
    public function driverForMessage(\App\Contracts\Messaging\MessagingMessage $message): ChannelDriver
    {
        if ($message->channel === 'whatsapp') {
            $account = $this->resolver->resolveForPatient($message->recipientId);
            $token = $account && ! empty($account->access_token)
                ? $account->access_token
                : config('services.meta.access_token');
            if ($account && $account->isConnected() && ! empty($token)) {
                return new MetaCloudWhatsAppDriver(
                    $token,
                    $account->phone_number_id,
                );
            }

            return new WhatsAppDriver();
        }

        return $this->driver($message->channel);
    }

    private function stubOrFuture(string $type, ChannelDriver $stub): ChannelDriver
    {
        // Only stubs exist today; future providers (twilio, meta_cloud) plug in here.
        return match ($type) {
            'stub', 'log' => $stub,
            default => $stub,
        };
    }
}

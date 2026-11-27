<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Contracts\Messaging\ChannelDriver;
use App\Contracts\Messaging\DriverResult;
use App\Contracts\Messaging\MessagingMessage;

class SmsDriver implements ChannelDriver
{
    /**
     * Stub: no external provider configured yet. The audit log is written by
     * NotificationService from the returned DriverResult. This method only
     * simulates the send so the real payload is captured for future wiring.
     */
    public function send(MessagingMessage $message): DriverResult
    {
        return new DriverResult(true, null, null, [
            'simulated' => true,
            'channel' => 'sms',
            'to' => $message->to,
            'body' => $message->body,
        ]);
    }
}

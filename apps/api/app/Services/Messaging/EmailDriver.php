<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Contracts\Messaging\ChannelDriver;
use App\Contracts\Messaging\DriverResult;
use App\Contracts\Messaging\MessagingMessage;
use App\Mail\TransactionalMail;
use Illuminate\Support\Facades\Mail;

class EmailDriver implements ChannelDriver
{
    public function send(MessagingMessage $message): DriverResult
    {
        try {
            Mail::to($message->to)->send(
                new TransactionalMail(
                    subject: $message->subject ?? 'Notificación',
                    body: $message->body ?? '',
                    recipientName: $message->recipientName,
                    actionLabel: $message->actionLabel,
                    actionUrl: $message->actionUrl,
                ),
            );

            return new DriverResult(true, null, null, ['to' => $message->to, 'provider' => 'email']);
        } catch (\Throwable $e) {
            return new DriverResult(false, null, $e->getMessage(), ['to' => $message->to, 'provider' => 'email']);
        }
    }
}
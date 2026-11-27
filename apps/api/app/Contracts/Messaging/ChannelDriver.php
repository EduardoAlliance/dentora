<?php

declare(strict_types=1);

namespace App\Contracts\Messaging;

interface ChannelDriver
{
    public function send(MessagingMessage $message): DriverResult;
}

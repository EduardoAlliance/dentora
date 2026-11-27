<?php

declare(strict_types=1);

namespace App\Contracts\Messaging;

class MessagingMessage
{
    public function __construct(
        public string $to,
        public string $channel,
        public ?string $subject = null,
        public ?string $body = null,
        public ?string $templateName = null,
        public array $variables = [],
        public ?string $recipientType = null,
        public ?string $recipientId = null,
        public ?string $tenantId = null,
        public array $meta = [],
        public ?string $recipientName = null,
        public ?string $actionLabel = null,
        public ?string $actionUrl = null,
    ) {
    }
}
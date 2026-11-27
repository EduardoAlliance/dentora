<?php

declare(strict_types=1);

namespace App\Contracts\Messaging;

class DriverResult
{
    public function __construct(
        public bool $ok,
        public ?string $providerMessageId = null,
        public ?string $error = null,
        public array $raw = [],
    ) {
    }
}

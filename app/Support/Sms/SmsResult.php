<?php

declare(strict_types=1);

namespace App\Support\Sms;

final readonly class SmsResult
{
    private function __construct(
        public bool $accepted,
        public ?string $providerId,
        public ?string $error,
    ) {}

    public static function accepted(?string $providerId = null): self
    {
        return new self(true, $providerId, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }
}

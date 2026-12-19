<?php

declare(strict_types=1);

namespace App\Support\Otp;

use Carbon\CarbonImmutable;

/** A code that went out, with what a client needs to draw the challenge. */
final readonly class OtpSent
{
    public function __construct(
        public string $maskedDestination,
        public CarbonImmutable $expiresAt,
        public CarbonImmutable $resendAvailableAt,
        public int $attemptsLeft,
    ) {}
}

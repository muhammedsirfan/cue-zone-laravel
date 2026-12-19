<?php

declare(strict_types=1);

namespace App\Support\Otp;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;

/**
 * The answer carries no count of attempts left: a client that must not learn
 * whether a code is pending gets the same body for a wrong code and for none.
 */
final readonly class OtpVerification
{
    /** @param  ?FoundationApiError  $error  null when the code verified */
    public function __construct(public ?FoundationApiError $error = null) {}

    public function verified(): bool
    {
        return ! $this->error instanceof FoundationApiError;
    }

    public function assertVerified(): void
    {
        if ($this->error instanceof FoundationApiError) {
            throw ApiException::of($this->error);
        }
    }
}

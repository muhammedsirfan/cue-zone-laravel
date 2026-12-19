<?php

declare(strict_types=1);

namespace App\Support\Privacy;

/**
 * Why a source will not let a subject be erased. The code is machine-readable and
 * stable; the message is shown to the operator, and to a customer in the app.
 */
final readonly class ErasureRefusal
{
    public function __construct(
        public string $code,
        public string $message,
    ) {}

    /** @return array{code: string, message: string} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'message' => $this->message];
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Voice;

final readonly class VoiceResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(
        public bool $ok,
        public ?string $ref,
        public ?string $error,
        public array $data,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function ok(?string $ref = null, array $data = []): self
    {
        return new self(true, $ref, null, $data);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error, []);
    }
}

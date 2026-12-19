<?php

declare(strict_types=1);

namespace App\Support\Voice;

final readonly class VoiceEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public VoiceEventType $type,
        public ?string $callRef,
        public ?string $lineRef,
        public array $payload = [],
    ) {}
}

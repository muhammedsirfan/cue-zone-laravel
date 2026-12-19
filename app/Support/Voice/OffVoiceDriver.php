<?php

declare(strict_types=1);

namespace App\Support\Voice;

use App\Contracts\VoiceAgentDriver;

/** Default driver: AI voice is not switched on, so every action is refused. */
final class OffVoiceDriver implements VoiceAgentDriver
{
    private const string REASON = 'AI voice is not enabled on this platform.';

    public function name(): string
    {
        return 'off';
    }

    public function isAvailable(): bool
    {
        return false;
    }

    public function setupAgent(array $settings): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function connectNumber(array $line): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function sendOwnershipCode(string $businessNumberE164, string $code): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function testIncoming(string $lineRef): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function testOutgoing(string $lineRef, string $toE164): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function checkLineHealth(string $lineRef): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function startOutgoingCall(string $lineRef, string $toE164, array $context): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function transferCall(string $callRef, string $toE164): VoiceResult
    {
        return VoiceResult::failed(self::REASON);
    }

    public function parseEvent(array $payload, array $headers): ?VoiceEvent
    {
        return null;
    }
}

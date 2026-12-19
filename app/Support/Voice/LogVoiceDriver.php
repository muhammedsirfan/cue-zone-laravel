<?php

declare(strict_types=1);

namespace App\Support\Voice;

use App\Contracts\VoiceAgentDriver;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Local driver: writes each action to the log and succeeds, so the AI screens
 * can be clicked through without a platform account. Phone numbers keep only
 * their last two digits and ownership codes are never written.
 */
final class LogVoiceDriver implements VoiceAgentDriver
{
    public function name(): string
    {
        return 'log';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function setupAgent(array $settings): VoiceResult
    {
        return $this->log('setup_agent', ['vendor_id' => $settings['vendor_id'], 'languages' => $settings['languages']]);
    }

    public function connectNumber(array $line): VoiceResult
    {
        return $this->log('connect_number', ['method' => $line['method'], 'number' => $this->mask($line['business_number'])]);
    }

    public function sendOwnershipCode(string $businessNumberE164, string $code): VoiceResult
    {
        return $this->log('send_ownership_code', ['number' => $this->mask($businessNumberE164)]);
    }

    public function testIncoming(string $lineRef): VoiceResult
    {
        return $this->log('test_incoming', ['line' => $lineRef]);
    }

    public function testOutgoing(string $lineRef, string $toE164): VoiceResult
    {
        return $this->log('test_outgoing', ['line' => $lineRef, 'to' => $this->mask($toE164)]);
    }

    public function checkLineHealth(string $lineRef): VoiceResult
    {
        return $this->log('check_line_health', ['line' => $lineRef]);
    }

    public function startOutgoingCall(string $lineRef, string $toE164, array $context): VoiceResult
    {
        return $this->log('start_outgoing_call', ['line' => $lineRef, 'to' => $this->mask($toE164)]);
    }

    public function transferCall(string $callRef, string $toE164): VoiceResult
    {
        return $this->log('transfer_call', ['call' => $callRef, 'to' => $this->mask($toE164)]);
    }

    public function parseEvent(array $payload, array $headers): ?VoiceEvent
    {
        return null;
    }

    private function mask(string $number): string
    {
        return (str_starts_with($number, '+') ? '+' : '').'****'.mb_substr($number, -2);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $action, array $context): VoiceResult
    {
        Log::info("voice.{$action}", $context);

        return VoiceResult::ok('log-'.Str::uuid());
    }
}

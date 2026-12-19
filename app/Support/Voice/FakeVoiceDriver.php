<?php

declare(strict_types=1);

namespace App\Support\Voice;

use App\Contracts\VoiceAgentDriver;
use PHPUnit\Framework\Assert;

/**
 * Test driver: records every action and succeeds, or refuses them all while
 * `$failWith` is set. Webhook payloads shaped `{type, call_ref, line_ref}` parse.
 */
final class FakeVoiceDriver implements VoiceAgentDriver
{
    /** @var list<array{action: string, arguments: array<int, mixed>}> */
    public array $actions = [];

    public ?string $failWith = null;

    public function name(): string
    {
        return 'fake';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function setupAgent(array $settings): VoiceResult
    {
        return $this->record('setupAgent', [$settings]);
    }

    public function connectNumber(array $line): VoiceResult
    {
        return $this->record('connectNumber', [$line]);
    }

    public function sendOwnershipCode(string $businessNumberE164, string $code): VoiceResult
    {
        return $this->record('sendOwnershipCode', [$businessNumberE164, $code]);
    }

    public function testIncoming(string $lineRef): VoiceResult
    {
        return $this->record('testIncoming', [$lineRef]);
    }

    public function testOutgoing(string $lineRef, string $toE164): VoiceResult
    {
        return $this->record('testOutgoing', [$lineRef, $toE164]);
    }

    public function checkLineHealth(string $lineRef): VoiceResult
    {
        return $this->record('checkLineHealth', [$lineRef]);
    }

    public function startOutgoingCall(string $lineRef, string $toE164, array $context): VoiceResult
    {
        return $this->record('startOutgoingCall', [$lineRef, $toE164, $context]);
    }

    public function transferCall(string $callRef, string $toE164): VoiceResult
    {
        return $this->record('transferCall', [$callRef, $toE164]);
    }

    public function parseEvent(array $payload, array $headers): ?VoiceEvent
    {
        $type = VoiceEventType::tryFrom((string) ($payload['type'] ?? ''));

        return $type === null ? null : new VoiceEvent(
            $type,
            isset($payload['call_ref']) ? (string) $payload['call_ref'] : null,
            isset($payload['line_ref']) ? (string) $payload['line_ref'] : null,
            $payload,
        );
    }

    public function assertCalled(string $action): void
    {
        Assert::assertContains($action, array_column($this->actions, 'action'), "The voice driver's {$action}() was not called.");
    }

    public function assertNothingCalled(): void
    {
        Assert::assertSame([], $this->actions, 'The voice driver was called.');
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private function record(string $action, array $arguments): VoiceResult
    {
        $this->actions[] = ['action' => $action, 'arguments' => $arguments];

        return $this->failWith === null
            ? VoiceResult::ok('fake-'.count($this->actions))
            : VoiceResult::failed($this->failWith);
    }
}

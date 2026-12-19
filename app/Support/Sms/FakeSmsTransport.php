<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\SmsTransport;
use PHPUnit\Framework\Assert;

/** Test driver: records every send, and refuses them all while `$failWith` is set. */
final class FakeSmsTransport implements SmsTransport
{
    /** @var list<array{to: string, text: string}> */
    public array $sent = [];

    public ?string $failWith = null;

    public function send(string $toE164, string $text): SmsResult
    {
        $this->sent[] = ['to' => $toE164, 'text' => $text];

        return $this->failWith === null
            ? SmsResult::accepted('fake-'.count($this->sent))
            : SmsResult::failed($this->failWith);
    }

    public function assertSentTo(string $toE164, ?string $text = null): void
    {
        $matches = array_filter(
            $this->sent,
            fn (array $message): bool => $message['to'] === $toE164 && ($text === null || $message['text'] === $text),
        );

        Assert::assertNotEmpty($matches, "No SMS was sent to {$toE164}".($text === null ? '.' : ' with that text.'));
    }

    public function assertNothingSentTo(string $toE164): void
    {
        Assert::assertEmpty(
            array_filter($this->sent, fn (array $message): bool => $message['to'] === $toE164),
            "An SMS was sent to {$toE164}.",
        );
    }
}

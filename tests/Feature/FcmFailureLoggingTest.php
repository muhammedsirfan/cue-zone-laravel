<?php

declare(strict_types=1);

use App\Support\Fcm\FcmService;
use App\Support\Fcm\PushMessage;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Exception\Messaging\InvalidMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\SendReport;

function pushMessage(): PushMessage
{
    return new PushMessage(title: 'Test', body: 'Hai');
}

/** The whole-payload rejection that silently failed every device in practice. */
function tokenRejectedPayload(string $token): SendReport
{
    return SendReport::failure(
        MessageTarget::with(MessageTarget::TOKEN, $token),
        new InvalidMessage('Invalid JSON payload received. Unknown name "fcm_options".'),
    );
}

it('logs why firebase refused a token', function (): void {
    Log::spy();
    fakeMessaging(static fn (string $token): SendReport => tokenDead($token));

    app(FcmService::class)->sendToTokens(['token-a'], pushMessage());

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'FCM did not deliver a push notification.'
            && $context['reason'] === 'Requested entity was not found.'
            && $context['error'] === Kreait\Firebase\Exception\Messaging\NotFound::class
            && $context['outcome'] === 'Dead'
            && $context['tokens_affected'] === 1);
});

it('groups one line per distinct error rather than one per token', function (): void {
    Log::spy();
    // A rejected payload fails every device identically; the log must not flood.
    fakeMessaging(static fn (string $token): SendReport => tokenRejectedPayload($token));

    app(FcmService::class)->sendToTokens(['a', 'b', 'c'], pushMessage());

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $context['tokens_affected'] === 3
            && str_contains($context['reason'], 'fcm_options'));
});

it('separates distinct errors into their own entries', function (): void {
    Log::spy();
    fakeMessaging(static fn (string $token): SendReport => $token === 'dead'
        ? tokenDead($token)
        : tokenTransient($token));

    app(FcmService::class)->sendToTokens(['dead', 'flaky'], pushMessage());

    Log::shouldHaveReceived('warning')->twice();
});

it('truncates the token it logs, since a token identifies a device', function (): void {
    Log::spy();
    fakeMessaging(static fn (string $token): SendReport => tokenDead($token));

    app(FcmService::class)->sendToTokens(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaa:secret'], pushMessage());

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => ! str_contains($context['sample_token'], 'secret')
            && ! str_contains($context['sample_token'], 'aaaaaa')
            && str_starts_with($context['sample_token'], 'sha256:'));
});

it('stays quiet when every token is delivered', function (): void {
    Log::spy();
    fakeMessaging();

    app(FcmService::class)->sendToTokens(['token-a', 'token-b'], pushMessage());

    Log::shouldNotHaveReceived('warning');
});

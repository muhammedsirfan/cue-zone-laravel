<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    config()->set('mail.default', 'brevo');
    config()->set('mail.mailers.brevo', [
        'transport' => 'brevo',
        'key' => 'test-key',
        'endpoint' => 'https://api.brevo.com/v3/smtp/email',
    ]);
    config()->set('mail.from', ['address' => 'from@app.test', 'name' => 'App']);
});

it('sends a raw mail through the brevo transport', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<abc@brevo>'], 201)]);

    Mail::html('<p>Hi there</p>', function ($message): void {
        $message->to('user@example.com')->subject('Welcome');
    });

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.brevo.com/v3/smtp/email'
        && $request->hasHeader('api-key', 'test-key')
        && $request['subject'] === 'Welcome'
        && str_contains((string) $request['htmlContent'], 'Hi there')
        && $request['sender'] === ['email' => 'from@app.test', 'name' => 'App']
        && $request['to'] === [['email' => 'user@example.com']]);
});

it('includes cc, bcc and reply-to recipients', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response([], 201)]);

    Mail::html('<p>Hi</p>', function ($message): void {
        $message->to('user@example.com')
            ->cc('cc@example.com')
            ->bcc('bcc@example.com')
            ->replyTo('reply@example.com')
            ->subject('Digest');
    });

    Http::assertSent(fn (Request $request): bool => $request['cc'] === [['email' => 'cc@example.com']]
        && $request['bcc'] === [['email' => 'bcc@example.com']]
        && $request['replyTo'] === ['email' => 'reply@example.com']);
});

it('sends attachments as base64 content', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response([], 201)]);

    Mail::html('<p>Hi</p>', function ($message): void {
        $message->to('user@example.com')
            ->subject('With file')
            ->attachData('file-body', 'report.txt', ['mime' => 'text/plain']);
    });

    Http::assertSent(fn (Request $request): bool => $request['attachment'] === [[
        'name' => 'report.txt',
        'content' => base64_encode('file-body'),
    ]]);
});

it('throws a transport exception when brevo rejects the request', function (): void {
    Http::fake(['api.brevo.com/*' => Http::response(['message' => 'Bad key'], 401)]);

    expect(fn () => Mail::html('<p>Hi</p>', function ($message): void {
        $message->to('user@example.com')->subject('Fails');
    }))->toThrow(Symfony\Component\Mailer\Exception\TransportException::class);
});

it('wraps connection failures (dns/timeout) in a transport exception', function (): void {
    Http::fake(fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: Resolving timed out'));

    expect(fn () => Mail::html('<p>Hi</p>', function ($message): void {
        $message->to('user@example.com')->subject('Times out');
    }))->toThrow(Symfony\Component\Mailer\Exception\TransportException::class);
});

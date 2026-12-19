<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Jobs\SendOneTimeCodeEmail;
use App\Jobs\SendOneTimeCodeSms;
use App\Mail\OneTimeCodeMail;
use App\Models\OneTimeCode;
use App\Support\Api\ApiException;
use App\Support\Otp\OtpService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/** @return ArrayObject<int, string> */
function captureLogs(): ArrayObject
{
    $logged = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logged): void {
        $logged->append($event->level.' '.$event->message.' '.json_encode($event->context, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    });

    return $logged;
}

it('keeps an SMS code out of every log record, job payload and exception message across send, verify and failure paths', function (): void {
    config(['security.otp.limits.max_attempts' => 2, 'security.otp.limits.max_wrong_per_day' => 0]);
    $logged = captureLogs();
    $otp = app(OtpService::class);
    $phone = '+15560100001';
    $messages = [];
    $capture = static function (callable $call) use (&$messages): void {
        try {
            $call();
        } catch (Throwable $e) {
            $messages[] = $e->getMessage();
        }
    };

    Queue::fake();
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone);
    $jobs = Queue::pushed(SendOneTimeCodeSms::class);
    expect($jobs)->toHaveCount(1);
    $job = $jobs->first();
    $serialized = serialize($job);

    // Deliver for real to learn the code, then keep probing the other paths.
    $job->handle($sms = app(SmsTransport::class));
    preg_match('/\d{6}/', (string) end($sms->sent)['text'], $match);
    $code = $match[0];

    $capture(fn () => $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone));
    $otp->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone, $code === '111111' ? '222222' : '111111');
    $otp->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone, $code === '111111' ? '222222' : '111111');
    $locked = $otp->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone, $code);
    $capture(fn () => $locked->assertVerified());
    $capture(fn () => $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, 'not a number'));

    $sms->failWith = 'gateway down';
    $failing = new SendOneTimeCodeSms($phone, 'missing-key', 5, 'en');
    $capture(fn () => $failing->handle($sms));

    expect($messages)->not->toBeEmpty();
    foreach ($messages as $message) {
        expect($message)->not->toContain($code);
    }

    expect($serialized)->not->toContain($code)
        ->and(implode("\n", $logged->getArrayCopy()))->not->toContain($code)
        ->and(OneTimeCode::query()->get()->toJson())->not->toContain($code);
});

it('keeps an email code out of every log record, queued payload and subject', function (): void {
    Mail::fake();
    $logged = captureLogs();

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');
    $mail = Mail::sent(OneTimeCodeMail::class)->sole();
    $payload = serialize($mail);
    preg_match('/\b(\d{6})\b/', strip_tags($mail->render()), $match);
    $code = $match[1];

    app(OtpService::class)->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test', $code);

    expect($payload)->not->toContain($code)
        ->and($mail->envelope()->subject)->not->toContain($code)
        ->and(implode("\n", $logged->getArrayCopy()))->not->toContain($code);
});

it('puts the code in no serialized queue job for mail', function (): void {
    Queue::fake();

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');

    Mail::fake();
    Queue::assertPushed(SendOneTimeCodeEmail::class, function (SendOneTimeCodeEmail $job): bool {
        $payload = serialize($job);
        $job->handle();
        preg_match('/\b(\d{6})\b/', strip_tags(Mail::sent(OneTimeCodeMail::class)->sole()->render()), $match);

        expect($payload)->not->toContain($match[1]);

        return true;
    });
});

it('counts an IPv4-mapped IPv6 source and the IPv4 it wraps as one source', function (): void {
    config(['security.otp.limits.cooldown_seconds' => 45]);
    $otp = app(OtpService::class);

    request()->server->set('REMOTE_ADDR', '203.0.113.7');
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001');

    request()->server->set('REMOTE_ADDR', '::ffff:203.0.113.7');
    expect(fn () => $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001'))
        ->toThrow(ApiException::class);
    expect(OneTimeCode::query()->pluck('ip')->unique()->all())->toBe(['203.0.113.7']);
});

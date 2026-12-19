<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Jobs\SendOneTimeCodeEmail;
use App\Jobs\SendOneTimeCodeSms;
use App\Mail\OneTimeCodeMail;
use App\Models\OneTimeCode;
use App\Support\Otp\FixedCode;
use App\Support\Otp\OtpService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

function sendEmailCode(string $address = 'ann@example.test'): OneTimeCodeMail
{
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $address);

    return Mail::sent(OneTimeCodeMail::class)->sole();
}

it('mails without the code in the mailable or the subject', function (): void {
    Mail::fake();

    $mail = sendEmailCode();
    // Before rendering, which fills the mailable with the view data.
    $payload = serialize($mail);
    preg_match('/\b(\d{6})\b/', strip_tags($mail->render()), $match);
    $code = $match[1];

    expect($mail->hasTo('ann@example.test'))->toBeTrue()
        ->and($payload)->not->toContain($code)
        ->and($mail->envelope()->subject)->toBe('Your verification code')
        ->and($mail->envelope()->subject)->not->toContain($code)
        ->and(OneTimeCode::query()->sole()->code_hash)->toBe(OneTimeCode::hash($code));
});

it('queues the mail job with the code stashed in the cache and not in the payload', function (): void {
    Queue::fake();
    Mail::fake();

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');

    Queue::assertPushed(SendOneTimeCodeEmail::class, function (SendOneTimeCodeEmail $job): bool {
        $payload = serialize($job);
        $job->handle();
        preg_match('/\b(\d{6})\b/', strip_tags(Mail::sent(OneTimeCodeMail::class)->sole()->render()), $match);

        expect($payload)->not->toContain($match[1])
            ->and(serialize(Cache::driver('array')->getStore()))->not->toContain($match[1]);

        return true;
    });
});

it('queues the same job and cache write for an unknown email and mails nothing', function (): void {
    Queue::fake();
    Mail::fake();
    $otp = app(OtpService::class);
    $writes = [];
    Event::listen(Illuminate\Cache\Events\KeyWritten::class, function ($event) use (&$writes): void {
        $writes[] = explode(':', $event->key)[0].':'.explode(':', $event->key)[1];
    });

    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'known@example.test');
    $known = $writes;
    $writes = [];
    $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'unknown@example.test', deliver: false);

    Queue::assertPushed(SendOneTimeCodeEmail::class, 2);
    expect($writes)->toBe($known);

    $jobs = Queue::pushed(SendOneTimeCodeEmail::class);
    $jobs[0]->handle();
    $jobs[1]->handle();

    Mail::assertSent(OneTimeCodeMail::class, 1);
    Mail::assertSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo('known@example.test'));
    Mail::assertNotSent(OneTimeCodeMail::class, fn (OneTimeCodeMail $mail): bool => $mail->hasTo('unknown@example.test'));
});

it('writes the email address nowhere in clear text but the queued mail', function (): void {
    Mail::fake();
    sendEmailCode();

    expect(json_encode(DB::table('one_time_codes')->get()->all()))->not->toContain('ann@example.test');
});

it('fails to render once the code has left the cache', function (): void {
    Mail::fake();
    $mail = sendEmailCode();

    $this->travel(11)->minutes();

    $mail->render();
})->throws(RuntimeException::class, 'no longer available');

it('verifies the code that was mailed', function (): void {
    Mail::fake();
    $mail = sendEmailCode();
    preg_match('/\b(\d{6})\b/', strip_tags($mail->render()), $match);

    expect(app(OtpService::class)->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'Ann@Example.test', $match[1])->verified())->toBeTrue();
});

it('words the mail in Arabic', function (): void {
    Mail::fake();
    app()->setLocale('ar');
    $mail = sendEmailCode();

    expect($mail->envelope()->subject)->toBe('رمز التحقق الخاص بك')
        ->and($mail->render())->toContain('رمز');
});

it('issues the fixed code only to a listed prefix, outside production', function (): void {
    config(['security.otp.fixed_code' => '123456', 'security.otp.fixed_code_destinations' => '+15550100, +44770090']);

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBe('123456')
        ->and(FixedCode::for(OtpChannelEnum::Sms, '+447700900123'))->toBe('123456')
        ->and(FixedCode::for(OtpChannelEnum::Sms, '+15560100001'))->toBeNull()
        ->and(FixedCode::for(OtpChannelEnum::Email, '+15550100001'))->toBeNull();
});

it('never issues the fixed code in production or on an unknown environment name', function (string $environment): void {
    config(['security.otp.fixed_code' => '123456', 'security.otp.fixed_code_destinations' => '+15550100']);
    app()->detectEnvironment(fn (): string => $environment);

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBeNull();
})->with(['production', 'prod', 'Production']);

it('never issues the fixed code on staging', function (): void {
    config(['security.otp.fixed_code' => '123456', 'security.otp.fixed_code_destinations' => '+15550100']);
    app()->detectEnvironment(fn (): string => 'staging');

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBeNull();
});

it('allows the fixed code in local and development', function (string $environment): void {
    config(['security.otp.fixed_code' => '123456', 'security.otp.fixed_code_destinations' => '+15550100']);
    app()->detectEnvironment(fn (): string => $environment);

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBe('123456');
})->with(['local', 'development']);

it('takes an exact number as a fixed-code destination, and no prefix shorter than eight digits', function (): void {
    config(['security.otp.fixed_code' => '123456', 'security.otp.fixed_code_destinations' => '+1555010, +15550100001']);

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBe('123456')
        ->and(FixedCode::for(OtpChannelEnum::Sms, '+15550100002'))->toBeNull()
        ->and(FixedCode::for(OtpChannelEnum::Sms, '+15550109999'))->toBeNull();
});

it('ignores a fixed code that is not exactly six digits, and prefixes that are too broad', function (string $code, string $prefixes): void {
    config(['security.otp.fixed_code' => $code, 'security.otp.fixed_code_destinations' => $prefixes]);

    expect(FixedCode::for(OtpChannelEnum::Sms, '+15550100001'))->toBeNull();
})->with([
    ['12345', '+15550100'],
    ['1234567', '+15550100'],
    ['12345a', '+15550100'],
    ["123456\n", '+15550100'],
    ['123456', ''],
    ['123456', '+'],
    ['123456', '+1'],
    ['123456', '+1555'],
    ['123456', '+1555010'],
    ['123456', '1555'],
]);

it('stores the hash of the fixed code, sends no SMS, and logs without the code', function (): void {
    config(['security.otp.fixed_code' => '424242', 'security.otp.fixed_code_destinations' => '+15550100']);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');

    app(SmsTransport::class)->assertNothingSentTo('+15550100001');

    expect(OneTimeCode::query()->sole()->code_hash)->toBe(OneTimeCode::hash('424242'))
        ->and(implode("\n", $logged))->not->toContain('424242')->not->toContain('+15550100001')
        ->and(app(OtpService::class)->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001', '424242')->verified())->toBeTrue();
});

it('sends a random code to a number off the fixed list', function (): void {
    config(['security.otp.fixed_code' => '424242', 'security.otp.fixed_code_destinations' => '+15550100']);

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001');

    app(SmsTransport::class)->assertSentTo('+15560100001');
});

it('lets the log transport mask the code of an SMS', function (): void {
    config(['sms.driver' => 'log']);
    app()->forgetInstance(SmsTransport::class);
    app()->forgetInstance(OtpService::class);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context);
    });

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');

    expect(implode("\n", $logged))->toContain('sms.sent')->not->toMatch('/\d{6}/');
});

it('queues the SMS with the code stashed in the cache and not in the payload', function (): void {
    Queue::fake();

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001');

    app(SmsTransport::class)->assertNothingSentTo('+15560100001');
    Queue::assertPushed(SendOneTimeCodeSms::class, function (SendOneTimeCodeSms $job): bool {
        $payload = serialize($job);
        $code = null;
        $job->handle(app(SmsTransport::class));
        preg_match('/\d{6}/', app(SmsTransport::class)->sent[0]['text'], $match);
        $code = $match[0];

        expect($payload)->not->toContain($code)
            ->and(OneTimeCode::query()->sole()->code_hash)->toBe(OneTimeCode::hash($code));

        return true;
    });
});

it('queues a job for an unknown destination too, which sends nothing', function (): void {
    Queue::fake();

    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001', deliver: false);

    Queue::assertPushed(SendOneTimeCodeSms::class, function (SendOneTimeCodeSms $job): bool {
        $job->handle(app(SmsTransport::class));

        expect(app(SmsTransport::class)->sent)->toBe([]);

        return true;
    });
});

it('answers a real and an unknown destination alike', function (): void {
    Queue::fake();
    $otp = app(OtpService::class);

    $real = $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001');
    $unknown = $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100002', deliver: false);

    expect($unknown->attemptsLeft)->toBe($real->attemptsLeft)
        ->and($unknown->expiresAt->diffInSeconds($real->expiresAt, true))->toBeLessThan(2);
    Queue::assertPushed(SendOneTimeCodeSms::class, 2);
});

it('fails the job with a fixed message and logs the gateway error with the number masked', function (): void {
    Queue::fake();
    app(OtpService::class)->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15560100001');
    $sms = app(SmsTransport::class);
    $sms->failWith = 'rejected 555010 for +15560100001';
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.json_encode($event->context, JSON_UNESCAPED_UNICODE);
    });

    $failure = null;
    Queue::assertPushed(SendOneTimeCodeSms::class, function (SendOneTimeCodeSms $job) use ($sms, &$failure): bool {
        try {
            $job->handle($sms);
        } catch (RuntimeException $e) {
            $failure = $e->getMessage();
        }

        return true;
    });

    expect($failure)->toBe('The SMS transport refused a one-time code.')
        ->and(implode("\n", $logged))->toContain('••••01')->not->toContain('+15560100001')->not->toMatch('/\d{4,}/');
});

<?php

declare(strict_types=1);

use App\Contracts\SmsTransport;
use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Models\OneTimeCode;
use App\Support\Api\ApiException;
use App\Support\Otp\OtpSendWindow;
use App\Support\Otp\OtpSent;
use App\Support\Otp\OtpService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const OTP_PHONE = '+15550100001';

function otp(): OtpService
{
    return app(OtpService::class);
}

/** The six digits of the newest SMS the fake transport recorded. */
function smsCode(): string
{
    $sms = app(SmsTransport::class);
    preg_match('/\d{6}/', (string) end($sms->sent)['text'], $match);

    return $match[0];
}

function sendFails(callable $send, FoundationApiError $error): ApiException
{
    try {
        $send();
    } catch (ApiException $e) {
        expect($e->errorCode())->toBe($error);

        return $e;
    }

    throw new RuntimeException('Expected '.$error->value);
}

function rowFor(string $phone = OTP_PHONE, OtpPurposeEnum $purpose = OtpPurposeEnum::SignIn): OneTimeCode
{
    return OneTimeCode::query()
        ->where('identifier_hash', OneTimeCode::identifierHash(OtpChannelEnum::Sms, $phone))
        ->where('purpose', $purpose->value)
        ->latest('id')
        ->firstOrFail();
}

it('sends a code and verifies it once', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, smsCode())->verified())->toBeTrue()
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, smsCode())->error)->toBe(FoundationApiError::OtpInvalid);
});

it('stores the code and the destination only as hashes', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();

    $stored = json_encode(DB::table('one_time_codes')->get()->all());

    expect($stored)->not->toContain($code)->not->toContain(OTP_PHONE)
        ->and(rowFor()->code_hash)->toBe(OneTimeCode::hash($code))
        ->and(rowFor()->code_hash)->toMatch('/^[a-f0-9]{64}$/');
});

it('puts the code and the lifetime in the SMS text', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    app(SmsTransport::class)->assertSentTo(OTP_PHONE, 'Your verification code is '.smsCode().'. It expires in 5 minutes.');
});

it('masks the destination in the answer', function (): void {
    $sent = otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+1 (555) 010-0001');

    expect($sent->maskedDestination)->toBe('••••01')
        ->and($sent->attemptsLeft)->toBe(5)
        ->and($sent->expiresAt->isFuture())->toBeTrue()
        ->and(OtpChannelEnum::Email->mask('ann.lee@example.com'))->toBe('a***@example.com');
});

it('refuses a destination that cannot receive a code', function (OtpChannelEnum $channel, string $destination): void {
    otp()->send(OtpPurposeEnum::SignIn, $channel, $destination);
})->with([
    [OtpChannelEnum::Sms, '5550100001'],
    [OtpChannelEnum::Sms, '+0123456'],
    [OtpChannelEnum::Sms, '+1'],
    [OtpChannelEnum::Email, 'not-an-address'],
])->throws(InvalidArgumentException::class);

it('locks a code after the maximum wrong attempts and does not count further tries', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();

    foreach (range(1, 5) as $ignored) {
        expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->error)->toBe(FoundationApiError::OtpInvalid);
    }

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $code)->error)->toBe(FoundationApiError::OtpLocked)
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->error)->toBe(FoundationApiError::OtpLocked)
        ->and(rowFor()->attempts)->toBe(5);
});

it('does not count a try against an expired code', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();

    $this->travel(5)->minutes();

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->error)->toBe(FoundationApiError::OtpExpired)
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $code)->error)->toBe(FoundationApiError::OtpExpired)
        ->and(rowFor()->attempts)->toBe(0);
});

it('verifies a code up to its last second', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    $this->travel(4)->minutes();
    $this->travel(59)->seconds();

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, smsCode())->verified())->toBeTrue();
});

it('answers a challenge that was never requested like a wrong code', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    $missing = otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100099', '123456');
    $wrong = otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000');

    expect($missing)->toEqual($wrong);
});

it('does not let a code of one purpose verify another', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();

    expect(otp()->verify(OtpPurposeEnum::Verify, OtpChannelEnum::Sms, OTP_PHONE, $code)->verified())->toBeFalse()
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $code)->verified())->toBeTrue();
});

it('does not let a code verify for another destination or channel', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100002', smsCode())->verified())->toBeFalse()
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, OTP_PHONE, smsCode())->verified())->toBeFalse();
});

it('retires the previous code when a new one is sent', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $first = smsCode();

    $this->travel(46)->seconds();
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $second = smsCode();

    expect(OneTimeCode::query()->whereNull('invalidated_at')->count())->toBe(1);

    if ($first !== $second) {
        expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $first)->verified())->toBeFalse();
    }

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $second)->verified())->toBeTrue();
});

it('keeps a code of another purpose when a new one is sent', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $this->travel(46)->seconds();
    otp()->send(OtpPurposeEnum::Verify, OtpChannelEnum::Sms, OTP_PHONE);

    expect(OneTimeCode::query()->whereNull('invalidated_at')->count())->toBe(2);
});

it('makes a second send inside the cooldown wait', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    $error = sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);

    expect($error->meta()['retry_after'])->toBe(45)
        ->and($error->getHeaders()['Retry-After'])->toBe('45');

    $this->travel(44)->seconds();
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);

    $this->travel(1)->seconds();
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
});

it('keeps the cooldown and the destination caps per purpose', function (): void {
    config(['security.otp.limits.per_hour_any_source' => 1]);
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);
    otp()->send(OtpPurposeEnum::SignInStep, OtpChannelEnum::Sms, OTP_PHONE);
});

it('treats a parallel send for the same destination as a cooldown hit', function (): void {
    $held = Cache::lock('otp:send:sign_in:'.OneTimeCode::identifierHash(OtpChannelEnum::Sms, OTP_PHONE), 10);
    expect($held->get())->toBeTrue();

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);

    expect(OneTimeCode::query()->count())->toBe(0);
    app(SmsTransport::class)->assertNothingSentTo(OTP_PHONE);

    $held->release();
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
});

it('treats a parallel send from the same source as a cooldown hit and frees its locks', function (): void {
    $source = OtpSendWindow::source('127.0.0.1');
    $held = Cache::lock('otp:send:source:'.OneTimeCode::hash((string) $source), 10);
    expect($held->get())->toBeTrue();

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);

    $held->release();
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
});

it('releases its locks when a cap refuses the send', function (): void {
    config(['security.otp.limits.per_day' => 1]);
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $this->travel(46)->seconds();

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);

    expect(Cache::lock('otp:send:sign_in:'.OneTimeCode::identifierHash(OtpChannelEnum::Sms, OTP_PHONE), 10)->get())->toBeTrue();
});

it('caps the sends per hour from one source', function (): void {
    foreach (range(1, 5) as $ignored) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
        $this->travel(46)->seconds();
    }

    $error = sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);

    expect($error->meta()['retry_after'])->toBeGreaterThan(0)->toBeLessThanOrEqual(3600)
        ->and($error->getStatusCode())->toBe(429);
});

it('lets the hour cap lapse', function (): void {
    foreach (range(1, 5) as $ignored) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
        $this->travel(46)->seconds();
    }

    $this->travel(3600)->seconds();

    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(app(SmsTransport::class)->sent)->toHaveCount(6);
});

it('caps the sends to a destination from any source per hour', function (): void {
    config(['security.otp.limits.per_hour_any_source' => 2]);

    foreach (['203.0.113.1', '203.0.113.2'] as $ip) {
        app()->instance('request', Illuminate\Http\Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]));
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    }

    app()->instance('request', Illuminate\Http\Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.3']));

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);
});

it('caps the sends to a destination per display day and lifts the cap at the next one', function (): void {
    config(['security.otp.limits.per_day' => 3, 'security.otp.limits.per_hour' => 100, 'security.otp.limits.per_hour_any_source' => 100, 'app.display_timezone' => 'UTC']);
    $this->travelTo(today()->addHours(1));

    foreach (range(1, 3) as $ignored) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
        $this->travel(46)->seconds();
    }

    $error = sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);

    expect($error->meta()['retry_after'])->toBeGreaterThan(20 * 3600);

    $this->travelTo(today()->addDay()->addMinute());
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
});

it('starts the day cap at midnight of the display time zone', function (): void {
    config(['security.otp.limits.per_day' => 1, 'app.display_timezone' => 'Asia/Kolkata']);
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-03-10 18:00:00', 'UTC'));
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    // 18:40 UTC is 00:10 in Kolkata: a new display day.
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-03-10 18:40:00', 'UTC'));
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    $this->travelTo(Carbon\CarbonImmutable::parse('2026-03-10 19:30:00', 'UTC'));
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);
});

it('caps the sends from one source across destinations', function (): void {
    config(['security.otp.limits.per_hour_per_source' => 3]);

    foreach (range(1, 3) as $index) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+1555010000'.$index);
    }

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100009'), FoundationApiError::OtpSendLimit);
});

it('switches a cap off below one', function (): void {
    config(['security.otp.limits.per_hour' => 0, 'security.otp.limits.per_hour_any_source' => 0, 'security.otp.limits.per_day' => 0, 'security.otp.limits.per_hour_per_source' => 0]);

    foreach (range(1, 8) as $ignored) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
        $this->travel(46)->seconds();
    }

    expect(OneTimeCode::query()->count())->toBe(8);
});

it('folds an IPv6 address to its /64 and unwraps an IPv4-mapped one', function (): void {
    expect(OtpSendWindow::source('2001:db8:1:2:aaaa:bbbb:cccc:dddd'))->toBe('2001:db8:1:2::/64')
        ->and(OtpSendWindow::source('2001:db8:1:2:1::1'))->toBe('2001:db8:1:2::/64')
        ->and(OtpSendWindow::source('::ffff:203.0.113.7'))->toBe('203.0.113.7')
        ->and(OtpSendWindow::source('203.0.113.7'))->toBe('203.0.113.7')
        ->and(OtpSendWindow::source(null))->toBeNull()
        ->and(OtpSendWindow::source('nonsense'))->toBeNull();
});

it('lifts the cooldown and caps of a destination on unlock', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(otp()->unlock(OtpChannelEnum::Sms, '+1 555 010 0001'))->toBe(1);

    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(OneTimeCode::query()->count())->toBe(1);
});

it('sends the same way to a destination that has no account when delivery is off', function (): void {
    $queries = static function (callable $send): int {
        $count = 0;
        DB::listen(function () use (&$count): void {
            $count++;
        });
        $send();

        return $count;
    };

    $real = $queries(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001'));
    $unknown = $queries(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100002', deliver: false));

    expect($unknown)->toBe($real)
        ->and(app(SmsTransport::class)->sent)->toHaveCount(1);
    app(SmsTransport::class)->assertNothingSentTo('+15550100002');

    $first = otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100002', '123456');
    $real = otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001', '123456');
    expect($first)->toEqual($real);
});

it('applies the same caps to a destination that has no account', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, deliver: false);

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, deliver: false), FoundationApiError::OtpResendTooSoon);
});

it('uses the config limits', function (): void {
    config(['security.otp.limits.max_attempts' => 2, 'security.otp.limits.ttl_minutes' => 1]);
    $sent = otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect($sent->attemptsLeft)->toBe(2)
        ->and($sent->expiresAt->diffInSeconds(now(), true))->toBeLessThanOrEqual(60);
    app(SmsTransport::class)->assertSentTo(OTP_PHONE, 'Your verification code is '.smsCode().'. It expires in 1 minutes.');
});

it('turns a failed verification into a coded error', function (): void {
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    try {
        otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->assertVerified();
    } catch (ApiException $e) {
        expect($e->errorCode())->toBe(FoundationApiError::OtpInvalid)->and($e->meta())->toBe([]);

        return;
    }

    throw new RuntimeException('Expected an ApiException');
});

it('lets a project tune the limits key by key', function (): void {
    config(['security.otp.limits' => ['ttl_minutes' => 5, 'per_day' => 20], 'project.security.otp.limits' => ['per_day' => 3]]);

    App\Support\ProjectConfig::merge(app('config'));

    expect(config('security.otp.limits.per_day'))->toBe(3)
        ->and(config('security.otp.limits.ttl_minutes'))->toBe(5);
});

function fromIp(string $ip): void
{
    app()->instance('request', Illuminate\Http\Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]));
}

function widenSendLimits(array $except = []): void
{
    foreach (['per_hour', 'per_hour_any_source', 'per_day', 'per_day_any_source', 'per_hour_per_source', 'cooldown_seconds'] as $key) {
        if (! in_array($key, $except, true)) {
            config(["security.otp.limits.{$key}" => $key === 'cooldown_seconds' ? 0 : 1000]);
        }
    }
}

it('stops guessing for the day once the destination has used its wrong-guess ceiling across codes', function (): void {
    widenSendLimits();
    config(['security.otp.limits.max_attempts' => 3, 'security.otp.limits.max_wrong_per_day' => 4, 'app.display_timezone' => 'UTC']);
    $this->travelTo(today()->addHours(1));

    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    foreach (range(1, 3) as $ignored) {
        otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000');
    }

    $this->travel(1)->minutes();
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();
    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->error)->toBe(FoundationApiError::OtpInvalid);

    // The fourth wrong guess of the day used the budget: even the right code is refused.
    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $code)->error)->toBe(FoundationApiError::OtpLocked)
        ->and(otp()->verify(OtpPurposeEnum::Verify, OtpChannelEnum::Sms, OTP_PHONE, $code)->error)->toBe(FoundationApiError::OtpInvalid);

    $this->travelTo(today()->addDay()->addHour());
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, smsCode())->verified())->toBeTrue();
});

it('keeps a pending code valid when another source asks for a new one', function (): void {
    widenSendLimits();
    fromIp('203.0.113.1');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $owner = smsCode();

    fromIp('203.0.113.9');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(OneTimeCode::query()->whereNull('invalidated_at')->count())->toBe(2)
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $owner)->verified())->toBeTrue();
});

it('retires the previous code of the same source only', function (): void {
    widenSendLimits();
    fromIp('203.0.113.1');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    fromIp('203.0.113.9');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);

    expect(OneTimeCode::query()->whereNull('invalidated_at')->count())->toBe(2);
});

it('counts a wrong guess once however many codes are pending, and accepts any of them', function (): void {
    widenSendLimits();
    fromIp('203.0.113.1');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $first = smsCode();
    fromIp('203.0.113.9');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $second = smsCode();

    otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000');

    expect((int) OneTimeCode::query()->sum('attempts'))->toBe(1)
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $first === '000000' ? $second : $first)->verified())->toBeTrue();
});

it('spends one source\'s daily budget without touching another\'s', function (): void {
    widenSendLimits(['per_day']);
    config(['security.otp.limits.per_day' => 2, 'security.otp.limits.per_day_any_source' => 100]);

    fromIp('203.0.113.9');
    foreach (range(1, 2) as $ignored) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    }
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);

    fromIp('203.0.113.1');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
});

it('caps a destination per day across all sources', function (): void {
    widenSendLimits(['per_day_any_source']);
    config(['security.otp.limits.per_day_any_source' => 3]);

    foreach (['203.0.113.1', '203.0.113.2', '203.0.113.3'] as $ip) {
        fromIp($ip);
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    }

    fromIp('203.0.113.4');
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpSendLimit);
});

it('caps the SMS the whole app sends per hour and per day, and logs the ceiling without the number', function (string $window, string $key): void {
    widenSendLimits();
    config(["security.otp.limits.{$key}" => 2]);
    $logged = [];
    Illuminate\Support\Facades\Event::listen(Illuminate\Log\Events\MessageLogged::class, function ($event) use (&$logged): void {
        $logged[] = $event->level.$event->message.json_encode($event->context);
    });

    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100002');
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100003'), FoundationApiError::OtpSendLimit);

    expect(implode("\n", $logged))->toContain('warning')->toContain($window)->not->toContain('+1555')->not->toContain('0100003');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');
})->with([['hour', 'sms_per_hour'], ['day', 'sms_per_day']]);

it('switches the app-wide SMS ceilings off at zero', function (): void {
    widenSendLimits();
    config(['security.otp.limits.sms_per_hour' => 0, 'security.otp.limits.sms_per_day' => 0]);

    foreach (range(1, 5) as $index) {
        otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+1555010000'.$index);
    }

    expect(OneTimeCode::query()->count())->toBe(5);
});

it('limits SMS to the listed calling codes, and email never', function (): void {
    config(['security.otp.sms_country_prefixes' => '+1, +44']);

    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+15550100001');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+447700900123');
    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+33612345678'), FoundationApiError::OtpDestinationNotAllowed);
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, 'ann@example.test');

    expect(OneTimeCode::query()->count())->toBe(3);

    config(['security.otp.sms_country_prefixes' => '']);
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, '+33612345678');
});

it('derives its HMAC key from the app key for this use only', function (): void {
    $subkey = hash_hmac('sha256', 'one-time-codes', (string) config('app.key'));

    expect(OneTimeCode::hash('abc'))->toBe(hash_hmac('sha256', 'abc', $subkey))
        ->and(OneTimeCode::hash('abc'))->not->toBe(hash_hmac('sha256', 'abc', (string) config('app.key')));
});

it('keeps verifying, capping, unlocking and erasing across an APP_KEY rotation', function (): void {
    $old = (string) config('app.key');
    otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE);
    $code = smsCode();

    config(['app.key' => 'base64:'.base64_encode(str_repeat('n', 32)), 'app.previous_keys' => [$old]]);

    sendFails(fn (): OtpSent => otp()->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE), FoundationApiError::OtpResendTooSoon);
    expect(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, '000000')->error)->toBe(FoundationApiError::OtpInvalid)
        ->and(otp()->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, OTP_PHONE, $code)->verified())->toBeTrue()
        ->and(otp()->unlock(OtpChannelEnum::Sms, OTP_PHONE))->toBe(1);
});

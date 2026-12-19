<?php

declare(strict_types=1);

use App\Contracts\CaptchaVerifier;
use App\Support\Captcha\CaptchaVerdict;
use App\Support\Captcha\FakeCaptcha;
use App\Support\Captcha\NullCaptcha;
use App\Support\Captcha\TurnstileCaptcha;
use App\Support\ProjectConfig;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\GatewayCaptchaVerifier;

function bindCaptchaDriver(string $driver, array $drivers = []): void
{
    config(['captcha.driver' => $driver, 'captcha.drivers' => [...config('captcha.drivers'), ...$drivers]]);
    app()->forgetInstance(CaptchaVerifier::class);
}

function turnstile(): TurnstileCaptcha
{
    config(['captcha.secret' => 'secret-key']);

    return new TurnstileCaptcha;
}

beforeEach(function (): void {
    config(['captcha.hostnames' => []]);
});

it('resolves the driver named in the config', function (string $driver, string $class): void {
    bindCaptchaDriver($driver);

    expect(app(CaptchaVerifier::class))->toBeInstanceOf($class);
})->with([
    ['turnstile', TurnstileCaptcha::class],
    ['fake', FakeCaptcha::class],
    ['none', NullCaptcha::class],
]);

it('resolves a driver a project registers', function (): void {
    config(['project.integrations.captcha.drivers' => ['gateway' => GatewayCaptchaVerifier::class]]);
    ProjectConfig::merge(config());
    bindCaptchaDriver('gateway');

    expect(app(CaptchaVerifier::class))->toBeInstanceOf(GatewayCaptchaVerifier::class);
});

it('refuses a driver that is not registered or is not a class', function (): void {
    bindCaptchaDriver('missing');
    expect(fn () => app(CaptchaVerifier::class))->toThrow(InvalidArgumentException::class, 'CAPTCHA_DRIVER `missing`');

    bindCaptchaDriver('broken', ['broken' => 'App\\Nope']);
    expect(fn () => app(CaptchaVerifier::class))->toThrow(InvalidArgumentException::class, 'not a class');

    bindCaptchaDriver('wrong', ['wrong' => stdClass::class]);
    expect(fn () => app(CaptchaVerifier::class))->toThrow(InvalidArgumentException::class, CaptchaVerifier::class);
});

it('passes the fake driver on the answer pass and nothing else', function (): void {
    $fake = new FakeCaptcha;

    expect($fake->verify(null, 'pass', null))->toBe(CaptchaVerdict::Passed)
        ->and($fake->verify(null, ' pass ', null))->toBe(CaptchaVerdict::Passed)
        ->and($fake->verify(null, 'nope', null))->toBe(CaptchaVerdict::Wrong)
        ->and($fake->verify(null, 'expired', null))->toBe(CaptchaVerdict::Expired)
        ->and($fake->verify(null, '', null))->toBe(CaptchaVerdict::Missing)
        ->and($fake->verify(null, null, null))->toBe(CaptchaVerdict::Missing);
});

it('refuses to run the fake driver in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn (): CaptchaVerdict => (new FakeCaptcha)->verify(null, 'pass', null))->toThrow(LogicException::class);
});

it('never passes the none driver', function (): void {
    expect((new NullCaptcha)->verify(null, 'pass', null))->toBe(CaptchaVerdict::Wrong);
});

it('passes a token Turnstile accepts, sending the secret, token and address', function (): void {
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true, 'action' => 'staff_login'])]);

    expect(turnstile()->verify(null, 'tok-1', '203.0.113.7', 'staff_login'))->toBe(CaptchaVerdict::Passed);

    Http::assertSent(fn (Request $request): bool => $request->url() === TurnstileCaptcha::VERIFY_URL
        && $request['secret'] === 'secret-key'
        && $request['response'] === 'tok-1'
        && $request['remoteip'] === '203.0.113.7');
});

it('does not ask Turnstile for an empty token', function (): void {
    Http::fake();

    expect(turnstile()->verify(null, '  ', null))->toBe(CaptchaVerdict::Missing)
        ->and(turnstile()->verify(null, null, null))->toBe(CaptchaVerdict::Missing);

    Http::assertNothingSent();
});

it('refuses a token over 2048 characters without a request', function (): void {
    Http::fake();

    expect(turnstile()->verify(null, str_repeat('a', 2049), null))->toBe(CaptchaVerdict::Wrong);

    Http::assertNothingSent();
});

it('fails closed when no secret is configured', function (): void {
    Http::fake();
    config(['captcha.secret' => null]);

    expect((new TurnstileCaptcha)->verify(null, 'tok', null))->toBe(CaptchaVerdict::Wrong);

    Http::assertNothingSent();
});

it('refuses a token Turnstile rejects', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    expect(turnstile()->verify(null, 'tok', null))->toBe(CaptchaVerdict::Wrong);
});

it('reads a replayed token as expired and never caches a success', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(['success' => true])
        ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])]);
    $verifier = turnstile();

    expect($verifier->verify(null, 'tok', null))->toBe(CaptchaVerdict::Passed)
        ->and($verifier->verify(null, 'tok', null))->toBe(CaptchaVerdict::Expired);

    Http::assertSentCount(2);
});

it('fails closed on a non-2xx answer, even one that says success', function (int $status): void {
    Http::fake(['*' => Http::response(['success' => true], $status)]);

    expect(turnstile()->verify(null, 'tok', null))->toBe(CaptchaVerdict::Wrong);
})->with([400, 500, 503]);

it('fails closed when the request times out or the network is down', function (): void {
    Http::fake(['*' => fn (): never => throw new ConnectionException('cURL error 28: timed out')]);

    expect(turnstile()->verify(null, 'tok', null))->toBe(CaptchaVerdict::Wrong);
});

it('fails closed on an answer that is not JSON or lacks success', function (mixed $body): void {
    Http::fake(['*' => Http::response($body)]);

    expect(turnstile()->verify(null, 'tok', null))->toBe(CaptchaVerdict::Wrong);
})->with(['not json', '', [[]], [['success' => 'true']], [['success' => 1]]]);

it('refuses a token solved for another action', function (): void {
    Http::fake(['*' => Http::response(['success' => true, 'action' => 'customer_login'])]);

    expect(turnstile()->verify(null, 'tok', null, 'staff_login'))->toBe(CaptchaVerdict::Wrong);
});

it('refuses a token that names no action when one is required', function (): void {
    Http::fake(['*' => Http::response(['success' => true])]);

    expect(turnstile()->verify(null, 'tok', null, 'staff_login'))->toBe(CaptchaVerdict::Wrong);
});

it('accepts any action when none is required', function (): void {
    Http::fake(['*' => Http::response(['success' => true, 'action' => 'anything'])]);

    expect(turnstile()->verify(null, 'tok', null))->toBe(CaptchaVerdict::Passed);
});

it('checks the hostname when hostnames are configured', function (): void {
    config(['captcha.hostnames' => ['app.example.com']]);
    Http::fake(['*' => Http::sequence()
        ->push(['success' => true, 'hostname' => 'evil.example.net'])
        ->push(['success' => true])
        ->push(['success' => true, 'hostname' => 'app.example.com'])]);
    $verifier = turnstile();

    expect($verifier->verify(null, 'a', null))->toBe(CaptchaVerdict::Wrong)
        ->and($verifier->verify(null, 'b', null))->toBe(CaptchaVerdict::Wrong)
        ->and($verifier->verify(null, 'c', null))->toBe(CaptchaVerdict::Passed);
});

it('accepts a Cloudflare test-key answer outside production only', function (): void {
    $answer = ['success' => true, 'hostname' => 'example.com', 'metadata' => ['result_with_testing_key' => true]];
    config(['captcha.hostnames' => ['app.example.com']]);
    Http::fake(['*' => Http::response($answer)]);

    expect(turnstile()->verify(null, 'tok', null, 'staff_login'))->toBe(CaptchaVerdict::Passed);

    app()->detectEnvironment(fn (): string => 'production');

    expect(turnstile()->verify(null, 'tok', null, 'staff_login'))->toBe(CaptchaVerdict::Wrong);
});

it('refuses a Cloudflare test-key answer in production whatever else it says', function (): void {
    config(['captcha.hostnames' => ['app.example.com']]);
    Http::fake(['*' => Http::response([
        'success' => true,
        'hostname' => 'app.example.com',
        'action' => 'staff_login',
        'metadata' => ['result_with_testing_key' => true],
    ])]);
    app()->detectEnvironment(fn (): string => 'production');

    expect(turnstile()->verify(null, 'tok', null, 'staff_login'))->toBe(CaptchaVerdict::Wrong);
});

it('draws no challenge: the browser renders the widget', function (): void {
    expect((new TurnstileCaptcha)->challenge())->toBeNull()
        ->and((new FakeCaptcha)->challenge())->toBeNull();
});

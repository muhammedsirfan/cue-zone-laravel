<?php

declare(strict_types=1);

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::get('/_test/ip', fn (Request $request): string => (string) $request->ip());
    Route::get('/_test/host', fn (Request $request): string => $request->getHost().'|'.url('/'));
    Route::get('/_test/secure', fn (Request $request): string => $request->isSecure() ? 'yes' : 'no');
});

afterEach(function (): void {
    TrustProxies::flushState();
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

function clientIpSeenFrom(string $remoteAddr, string $host = 'localhost'): string
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->get("http://{$host}/_test/ip", ['X-Forwarded-For' => '1.2.3.4'])
        ->getContent();
}

/**
 * Runs the value through config/proxies.php, the way `.env` would.
 */
function trustProxiesFrom(string $env): void
{
    putenv('TRUSTED_PROXIES='.$env);
    $config = require config_path('proxies.php');
    putenv('TRUSTED_PROXIES');

    config(['proxies' => $config]);
}

it('trusts no proxy by default', function (): void {
    expect(config('proxies.trusted'))->toBe([]);
});

it('keeps REMOTE_ADDR when no proxy is configured', function (): void {
    trustProxiesFrom('');

    expect(clientIpSeenFrom('10.0.0.1'))->toBe('10.0.0.1');
});

it('keeps REMOTE_ADDR on a Forge host when no proxy is configured', function (): void {
    trustProxiesFrom('');

    expect(clientIpSeenFrom('10.0.0.9', 'x.on-forge.com'))->toBe('10.0.0.9');
});

it('reports the forwarded client for a caller inside a trusted CIDR', function (): void {
    trustProxiesFrom('10.0.0.0/8');

    expect(clientIpSeenFrom('10.0.0.1'))->toBe('1.2.3.4');
});

it('accepts entries with surrounding spaces', function (): void {
    trustProxiesFrom(' 192.168.0.0/16 , 10.0.0.1 ');

    expect(clientIpSeenFrom('192.168.4.5'))->toBe('1.2.3.4')
        ->and(clientIpSeenFrom('10.0.0.1'))->toBe('1.2.3.4');
});

it('keeps REMOTE_ADDR for a caller outside the trusted list', function (): void {
    trustProxiesFrom('10.0.0.0/8');

    expect(clientIpSeenFrom('198.51.100.9'))->toBe('198.51.100.9');
});

it('trusts every caller only for an explicit wildcard', function (): void {
    trustProxiesFrom('*');

    expect(clientIpSeenFrom('198.51.100.9'))->toBe('1.2.3.4');
});

it('does not read a partial wildcard as a wildcard', function (): void {
    trustProxiesFrom('**');

    expect(clientIpSeenFrom('198.51.100.9'))->toBe('198.51.100.9');
});

it('never trusts X-Forwarded-Host', function (): void {
    trustProxiesFrom('10.0.0.0/8');

    $content = test()
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->get('http://localhost/_test/host', ['X-Forwarded-Host' => 'evil.example'])
        ->getContent();

    expect($content)->not->toContain('evil.example')->toStartWith('localhost|');
});

it('reads X-Forwarded-Proto only from a trusted proxy', function (): void {
    trustProxiesFrom('10.0.0.1');

    $from = fn (string $remoteAddr): string => test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->get('http://localhost/_test/secure', ['X-Forwarded-Proto' => 'https'])
        ->getContent();

    expect($from('10.0.0.1'))->toBe('yes')->and($from('198.51.100.9'))->toBe('no');
});

it('ignores a spoofed X-Forwarded-For when no proxy is configured', function (): void {
    trustProxiesFrom('');

    $keys = collect(['1.1.1.1', '2.2.2.2'])->map(fn (string $spoofed): string => test()
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->get('/_test/ip', ['X-Forwarded-For' => $spoofed])
        ->getContent());

    expect($keys->unique()->all())->toBe(['10.0.0.1']);
});

it('ignores X-Forwarded-Host when no proxy is configured', function (): void {
    trustProxiesFrom('');

    $content = test()
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->get('http://localhost/_test/host', ['X-Forwarded-Host' => 'evil.example'])
        ->getContent();

    expect($content)->not->toContain('evil.example')->toStartWith('localhost|');
});

/**
 * Six requests spend the `password-reset` bucket; the seventh is refused. Each
 * one carries a different X-Forwarded-For, so a trusted header would hand out a
 * fresh bucket every time.
 */
function passwordResetStatuses(string $remoteAddr): array
{
    return collect(range(1, 7))->map(fn (int $n): int => test()
        ->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
        ->post(route('password.email'), ['email' => 'someone@example.com'], ['X-Forwarded-For' => "203.0.113.{$n}"])
        ->getStatusCode())->all();
}

it('keeps one rate-limit bucket for a caller who spoofs X-Forwarded-For with no proxy configured', function (): void {
    trustProxiesFrom('');

    expect(passwordResetStatuses('198.51.100.9')[6])->toBe(429);
});

it('keeps one rate-limit bucket for a caller outside the trusted list', function (): void {
    trustProxiesFrom('10.0.0.0/8');

    expect(passwordResetStatuses('198.51.100.9')[6])->toBe(429);
});

it('keys the rate limit on the forwarded client behind a trusted proxy', function (): void {
    trustProxiesFrom('10.0.0.0/8');

    expect(passwordResetStatuses('10.0.0.1'))->not->toContain(429);
});

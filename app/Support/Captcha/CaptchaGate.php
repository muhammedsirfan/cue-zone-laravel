<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Contracts\CaptchaVerifier;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Asks the verifier on behalf of a surface, and keeps the per-address budget of
 * refused answers. That budget is its own counter, so a refusal never feeds a
 * sign-in lockout (it could otherwise be used to lock someone else out), and an
 * address that keeps sending bad answers stops costing a provider call.
 */
final readonly class CaptchaGate
{
    public function __construct(private CaptchaVerifier $verifier) {}

    /** Gives back a slot taken by {@see RateLimiter::increment()}, never below zero. */
    public static function release(string $key, int $decay): void
    {
        if ((int) RateLimiter::attempts($key) > 0) {
            RateLimiter::decrement($key, $decay);
        }
    }

    /** Seconds until the address may try again, or null while it has refusals left. */
    public function blockedFor(?string $ip): ?int
    {
        $key = $this->refusalKey($ip);

        return RateLimiter::tooManyAttempts($key, (int) config('captcha.refusal_limit'))
            ? RateLimiter::availableIn($key)
            : null;
    }

    public function verify(string $population, ?string $key, ?string $answer, ?string $ip): CaptchaVerdict
    {
        $verdict = $this->verifier->verify($key, $answer, $ip, CaptchaSettings::action($population));

        // A missing answer cost the provider nothing, so it is not held against the address.
        if ($verdict !== CaptchaVerdict::Passed && $verdict !== CaptchaVerdict::Missing) {
            RateLimiter::hit($this->refusalKey($ip), (int) config('captcha.refusal_window_seconds'));
        }

        return $verdict;
    }

    private function refusalKey(?string $ip): string
    {
        return 'captcha-refused|'.ClientAddress::key($ip);
    }
}

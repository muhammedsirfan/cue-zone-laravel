<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * For an endpoint that sends a one-time code: once an address has asked for more
 * than `captcha.otp_after_requests` codes within the window, further requests
 * need a `captcha_token`. The count is per address and ignores the destination,
 * so a known number and an unknown one answer alike. Call {@see self::check()}
 * from the request's `passedValidation()`.
 */
final readonly class OtpRequestGate
{
    public function __construct(private CaptchaGate $gate) {}

    public function check(Request $request): void
    {
        if (! CaptchaSettings::enabledFor(CaptchaSettings::OTP)) {
            return;
        }

        $ip = $request->ip();
        $key = 'captcha-otp|'.ClientAddress::key($ip);
        $decay = (int) config('captcha.otp_window_minutes') * 60;

        // Count first, so parallel requests each see the others.
        RateLimiter::increment($key, $decay);

        if ((int) RateLimiter::attempts($key) <= (int) config('captcha.otp_after_requests')) {
            return;
        }

        $verdict = $this->answer($request, $ip);

        if ($verdict === CaptchaVerdict::Passed) {
            return;
        }

        CaptchaGate::release($key, $decay);

        throw $verdict instanceof CaptchaVerdict
            ? CaptchaSettings::refusal(CaptchaSettings::OTP, $verdict)
            : ApiException::of(FoundationApiError::TooManyRequests, ['retry_after' => (int) $this->gate->blockedFor($ip)]);
    }

    /** Null when the address has used up its refused answers. */
    private function answer(Request $request, ?string $ip): ?CaptchaVerdict
    {
        if ($this->gate->blockedFor($ip) !== null) {
            return null;
        }

        return $this->gate->verify(
            CaptchaSettings::OTP,
            $request->string('captcha_key')->value() ?: null,
            $request->string('captcha_token')->value() ?: null,
            $ip,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Contracts\CaptchaVerifier;
use LogicException;

/**
 * Development and tests: the answer `pass` passes and `expired` reads as an
 * expired token. Refused in production, where it would let any client through
 * with a known string.
 */
final class FakeCaptcha implements CaptchaVerifier
{
    public const string PASSING_ANSWER = 'pass';

    public const string EXPIRED_ANSWER = 'expired';

    public function challenge(): ?CaptchaChallenge
    {
        return null;
    }

    public function verify(?string $key, ?string $answer, ?string $ip, ?string $action = null): CaptchaVerdict
    {
        if (app()->isProduction()) {
            throw new LogicException('The fake CAPTCHA driver is not allowed in production.');
        }

        $answer = mb_trim((string) $answer);

        return match (true) {
            $answer === '' => CaptchaVerdict::Missing,
            $answer === self::PASSING_ANSWER => CaptchaVerdict::Passed,
            $answer === self::EXPIRED_ANSWER => CaptchaVerdict::Expired,
            default => CaptchaVerdict::Wrong,
        };
    }
}

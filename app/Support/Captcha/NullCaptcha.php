<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Contracts\CaptchaVerifier;

/**
 * For a project that uses no CAPTCHA: {@see CaptchaSettings} treats it as off, so
 * nothing asks for an answer, and should anything ask, nothing passes.
 */
final class NullCaptcha implements CaptchaVerifier
{
    public function challenge(): ?CaptchaChallenge
    {
        return null;
    }

    public function verify(?string $key, ?string $answer, ?string $ip, ?string $action = null): CaptchaVerdict
    {
        return CaptchaVerdict::Wrong;
    }
}

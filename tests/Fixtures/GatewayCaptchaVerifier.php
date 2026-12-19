<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Contracts\CaptchaVerifier;
use App\Support\Captcha\CaptchaChallenge;
use App\Support\Captcha\CaptchaVerdict;

/** Stands in for a project's own CAPTCHA driver. */
final class GatewayCaptchaVerifier implements CaptchaVerifier
{
    public function challenge(): ?CaptchaChallenge
    {
        return null;
    }

    public function verify(?string $key, ?string $answer, ?string $ip, ?string $action = null): CaptchaVerdict
    {
        return CaptchaVerdict::Passed;
    }
}

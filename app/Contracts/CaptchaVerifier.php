<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Support\Captcha\CaptchaChallenge;
use App\Support\Captcha\CaptchaVerdict;

/**
 * Checks the answer to a CAPTCHA. A project registers its own driver in
 * `config/project/integrations.php` under `captcha.drivers` and selects it
 * with `CAPTCHA_DRIVER`; the foundation ships `turnstile`, `fake` and `none`.
 */
interface CaptchaVerifier
{
    /** A challenge the server draws itself (an image), or null for a widget the browser renders. */
    public function challenge(): ?CaptchaChallenge;

    /**
     * Fails closed: an unreachable provider, an unusable answer or a bad
     * configuration is never `Passed`.
     *
     * @param  string|null  $key  Identifies a server-drawn challenge; null for a widget provider.
     * @param  string|null  $answer  The typed answer, or the token a widget produced.
     * @param  string|null  $action  What the answer must have been solved for, when the provider can tell.
     */
    public function verify(?string $key, ?string $answer, ?string $ip, ?string $action = null): CaptchaVerdict;
}

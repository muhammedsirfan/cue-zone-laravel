<?php

declare(strict_types=1);

namespace App\Support\Captcha;

/** A challenge the server draws, for a driver that does not use a browser widget. */
final readonly class CaptchaChallenge
{
    /** @param  string  $image  A `data:image/...;base64,...` URI. */
    public function __construct(public string $key, public string $image, public int $expiresIn) {}
}

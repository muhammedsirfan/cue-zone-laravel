<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Support\Otp\OtpSendWindow;

/**
 * The identity an address is counted under by the sign-in, CAPTCHA and rate-limit
 * counters. An IPv6 address is counted by its /64, since one subscriber holds the
 * whole /64 and could otherwise rotate addresses to start every counter from zero.
 */
final class ClientAddress
{
    public static function key(?string $ip): string
    {
        return OtpSendWindow::source($ip) ?? (string) $ip;
    }
}

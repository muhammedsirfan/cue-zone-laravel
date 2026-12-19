<?php

declare(strict_types=1);

namespace App\Support\Http;

/**
 * A browser can send bytes that are not UTF-8 and headers of any length, and strict MySQL refuses both, so every
 * column that stores a user agent gets it through here.
 */
final class UserAgent
{
    public const int AUDIT_MAX = 1023;

    public static function normalise(?string $userAgent, int $max): ?string
    {
        $agent = $userAgent === null ? '' : mb_trim(mb_scrub($userAgent, 'UTF-8'));

        return $agent === '' ? null : mb_substr($agent, 0, $max);
    }
}

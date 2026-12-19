<?php

declare(strict_types=1);

namespace App\Support\Otp;

use App\Support\SecretStash;
use SensitiveParameter;

/**
 * Holds a code, encrypted, until the mail or SMS that carries it is built. A
 * queued mail or job keeps the returned key, never the code: the payload sits in
 * the jobs and failed_jobs tables for days, and the code leaves the cache with
 * the code itself.
 */
final class CodeStash
{
    private const string SCOPE = 'otp:code';

    public static function put(#[SensitiveParameter] string $code): string
    {
        return SecretStash::put(self::SCOPE, $code, (int) config('security.otp.limits.ttl_minutes') + 5);
    }

    public static function get(string $key): string
    {
        return SecretStash::get(self::SCOPE, $key);
    }
}

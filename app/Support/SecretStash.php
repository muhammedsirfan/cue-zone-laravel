<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

/**
 * Holds a secret, encrypted, until the mail or SMS that carries it is built. A
 * queued mail, notification or job keeps the returned key, never the secret: the
 * payload sits in the jobs and failed_jobs tables for days, and the secret leaves
 * the cache on its own once the time to live is up.
 *
 * Each kind of secret has a scope, so a key from one cannot read another.
 */
final class SecretStash
{
    public static function put(string $scope, #[SensitiveParameter] string $secret, int $minutes): string
    {
        // Letters only, so a key can never contain a six digit code by chance.
        $key = Str::password(40, letters: true, numbers: false, symbols: false, spaces: false);

        Cache::put(self::cacheKey($scope, $key), Crypt::encryptString($secret), now()->addMinutes($minutes));

        return $key;
    }

    /**
     * @throws RuntimeException when the secret has expired or never existed
     */
    public static function get(string $scope, string $key): string
    {
        $stored = Cache::get(self::cacheKey($scope, $key));

        if (! is_string($stored)) {
            throw new RuntimeException("The {$scope} secret is no longer available.");
        }

        return Crypt::decryptString($stored);
    }

    private static function cacheKey(string $scope, string $key): string
    {
        return $scope.':'.$key;
    }
}

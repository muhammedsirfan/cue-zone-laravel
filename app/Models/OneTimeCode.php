<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OtpChannelEnum;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A code that was sent to a destination. The table holds HMACs only (see
 * {@see self::hash()}), so reading it never yields a usable code or an address.
 *
 * @property string $code_hash
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $created_at
 * @property string|null $ip
 *
 * @mixin IdeHelperOneTimeCode
 */
#[Fillable([
    'purpose',
    'channel',
    'identifier_hash',
    'code_hash',
    'attempts',
    'expires_at',
    'consumed_at',
    'invalidated_at',
    'ip',
])]
final class OneTimeCode extends Model
{
    /** The HMAC of a value under a subkey of the app key that only this table uses. */
    public static function hash(string $value): string
    {
        return self::hashUnder((string) config('app.key'), $value);
    }

    /**
     * The HMAC under the current key, then under each of `app.previous_keys`, so
     * a row written before an APP_KEY rotation is still found, counted and erased.
     *
     * @return list<string>
     */
    public static function hashes(string $value): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $key): string => self::hashUnder((string) $key, $value),
            [config('app.key'), ...(array) config('app.previous_keys')],
        )));
    }

    public static function identifierHash(OtpChannelEnum $channel, string $destination): string
    {
        return self::hash($channel->normalise($destination));
    }

    /** @return list<string> */
    public static function identifierHashes(OtpChannelEnum $channel, string $destination): array
    {
        return self::hashes($channel->normalise($destination));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'channel' => OtpChannelEnum::class,
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    private static function hashUnder(string $key, string $value): string
    {
        return hash_hmac('sha256', $value, hash_hmac('sha256', 'one-time-codes', $key));
    }
}

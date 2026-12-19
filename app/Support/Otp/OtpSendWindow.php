<?php

declare(strict_types=1);

namespace App\Support\Otp;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;

/**
 * The send rules as a pure function of the sends already made, so the limits
 * can be read, and tested, apart from the locks and queries around them.
 */
final class OtpSendWindow
{
    /**
     * @param  list<array{at: int, source: ?string}>  $sends  to this destination and purpose, since the earlier of an hour ago and the day start
     * @param  int  $sourceSendsLastHour  by this source to any destination in the last hour
     *
     * @throws ApiException
     */
    public static function assertAllowed(array $sends, int $sourceSendsLastHour, int $now, ?string $source, int $dayStart, int $dayEnd): void
    {
        $limits = (array) config('security.otp.limits');
        $cooldown = (int) $limits['cooldown_seconds'];
        $hourAgo = $now - 3600;

        $fromSource = array_values(array_filter($sends, static fn (array $send): bool => $send['source'] === $source));

        if ($fromSource !== []) {
            $elapsed = $now - max(array_column($fromSource, 'at'));

            if ($elapsed < $cooldown) {
                throw ApiException::of(FoundationApiError::OtpResendTooSoon, ['retry_after' => $cooldown - $elapsed]);
            }
        }

        $lastHour = static fn (array $list): array => array_values(array_filter($list, static fn (array $send): bool => $send['at'] > $hourAgo));
        $today = array_values(array_filter($sends, static fn (array $send): bool => $send['at'] >= $dayStart));

        $todayFromSource = array_values(array_filter($today, static fn (array $send): bool => $send['source'] === $source));

        $waits = array_filter([
            self::waitFor($lastHour($fromSource), (int) $limits['per_hour'], 3600, $now),
            self::waitFor($lastHour($sends), (int) $limits['per_hour_any_source'], 3600, $now),
            self::reached(count($todayFromSource), (int) $limits['per_day']) ? max(1, $dayEnd - $now) : null,
            self::reached(count($today), (int) $limits['per_day_any_source']) ? max(1, $dayEnd - $now) : null,
            self::reached($sourceSendsLastHour, (int) $limits['per_hour_per_source']) ? 1 : null,
        ]);

        if ($waits !== []) {
            throw ApiException::of(FoundationApiError::OtpSendLimit, ['retry_after' => max($waits)]);
        }
    }

    /**
     * The identity sends are counted under: an IPv4-mapped address as the IPv4
     * it wraps, an IPv6 address by its /64 (one subscriber holds the whole /64,
     * so counting single addresses would give them 2^64 of everything).
     */
    public static function source(?string $ip): ?string
    {
        $packed = $ip === null ? false : @inet_pton($ip);

        if ($packed === false) {
            return null;
        }

        if (mb_strlen($packed, '8bit') === 4) {
            return $ip;
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(mb_substr($packed, 12, null, '8bit'));
        }

        return inet_ntop(mb_substr($packed, 0, 8, '8bit').str_repeat("\0", 8)).'/64';
    }

    /**
     * Seconds until enough of the sends leave the window for one more to fit under the cap, or null when under it.
     *
     * @param  list<array{at: int, source: ?string}>  $sends
     */
    private static function waitFor(array $sends, int $cap, int $window, int $now): ?int
    {
        if (! self::reached(count($sends), $cap)) {
            return null;
        }

        $times = array_column($sends, 'at');
        sort($times);

        return max(1, $times[count($times) - $cap] + $window - $now);
    }

    /** A cap below 1 switches that limit off. */
    private static function reached(int $count, int $cap): bool
    {
        return $cap >= 1 && $count >= $cap;
    }
}

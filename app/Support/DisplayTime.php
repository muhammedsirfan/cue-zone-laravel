<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * The business time zone for code that has no viewer: queued jobs, mail, SMS
 * day caps, exports. Instants stay UTC; this only decides where a day starts.
 * On a request, `ViewerTimezone` answers that question and falls back to this.
 */
final class DisplayTime
{
    public static function name(): string
    {
        $name = config('app.display_timezone') ?: config('app.timezone', 'UTC');

        try {
            new DateTimeZone($name);
        } catch (Throwable) {
            throw new InvalidArgumentException("APP_DISPLAY_TIMEZONE [{$name}] is not a valid IANA time zone, for example Asia/Kolkata.");
        }

        return $name;
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::name());
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    public static function local(CarbonInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone(self::zone());
    }

    public static function iso(?CarbonInterface $instant): ?string
    {
        return $instant instanceof CarbonInterface ? self::local($instant)->toIso8601String() : null;
    }

    public static function startOfDay(?CarbonInterface $instant = null): CarbonImmutable
    {
        return ($instant instanceof CarbonInterface ? self::local($instant) : self::now())->startOfDay();
    }
}

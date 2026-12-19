<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeZone;
use Illuminate\Support\Facades\Cookie;
use Throwable;

/**
 * The timezone of whoever is looking at the page.
 *
 * Read from a cookie rather than a request header because it has to reach every
 * kind of request: Inertia visits, plain XHR, full page loads, and the CSV/XLSX
 * export links, which are ordinary `<a href>` navigations that carry no custom
 * headers.
 *
 * Only ever used to decide what "a day" means for a viewer — which rows fall in
 * a date range, which bucket a chart point belongs to. Instants themselves stay
 * in UTC everywhere.
 */
final class ViewerTimezone
{
    /** Set client-side on boot; see `resources/js/app.tsx`. */
    public const string COOKIE = 'viewer_timezone';

    /**
     * The viewer's IANA zone, falling back to the display zone.
     *
     * The cookie is attacker-controlled, so the value is validated against the
     * timezone database before it reaches a query.
     */
    public static function name(): string
    {
        $candidate = Cookie::get(self::COOKIE);

        if (! is_string($candidate) || $candidate === '') {
            return DisplayTime::name();
        }

        try {
            new DateTimeZone($candidate);
        } catch (Throwable) {
            return DisplayTime::name();
        }

        return $candidate;
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::name());
    }

    /**
     * The viewer's current offset from UTC as `+05:30`, for SQL that has to do
     * the conversion itself. A numeric offset is used rather than the zone name
     * because `CONVERT_TZ` with a named zone needs MySQL's timezone tables
     * loaded, which is not a safe assumption.
     *
     * The offset is taken at "now", so a range spanning a daylight-saving change
     * is bucketed by the offset in force today. That is a deliberate
     * simplification: the alternative is per-row conversion.
     */
    public static function offset(): string
    {
        $seconds = self::zone()->getOffset(now());
        $sign = $seconds < 0 ? '-' : '+';
        $minutes = abs($seconds) / 60;

        return sprintf('%s%02d:%02d', $sign, intdiv((int) $minutes, 60), (int) $minutes % 60);
    }
}

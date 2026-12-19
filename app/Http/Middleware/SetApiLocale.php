<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies `Accept-Language` to the request, limited to `mobile.locales`.
 *
 * Always sets a locale, falling back to `app.fallback_locale`: a long-lived worker would
 * otherwise carry the previous request's language into the next one. `app.locale` cannot be
 * the fallback, because `setLocale()` overwrites it with the previous request's language.
 */
final class SetApiLocale
{
    /**
     * The first language the client asked for that the project supports, in the
     * spelling the project configured, or null when none matches.
     */
    public static function negotiate(Request $request): ?string
    {
        /** @var list<string> $supported */
        $supported = config('mobile.locales', ['en']);

        foreach ($request->getLanguages() as $language) {
            $full = mb_strtolower(str_replace('_', '-', $language));
            $base = Str::before($full, '-');

            foreach ($supported as $candidate) {
                $lowered = mb_strtolower($candidate);

                if ($lowered === $full || $lowered === $base) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(self::negotiate($request) ?? (string) config('app.fallback_locale'));

        return $next($request);
    }
}

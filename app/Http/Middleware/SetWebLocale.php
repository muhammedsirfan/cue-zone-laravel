<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the signed-in user's locale when `app.locales` lists it, else `app.locale`.
 * `setLocale()` overwrites `app.locale`, so it is restored on terminate for tests and app-reusing processes.
 */
final class SetWebLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $default = (string) config('app.locale');
        $preferred = $request->user()?->locale;

        app()->setLocale(in_array($preferred, config('app.locales'), true) ? $preferred : $default);
        app()->terminating(function () use ($default): void {
            app()->setLocale($default);
        });

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Contracts\Panel;
use App\Support\Panels;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Sends a guest on a panel's paths (`/{panel}/...`) to that panel's login page,
 * and anyone else to `login`. Laravel asks in three places: the `auth`
 * middleware, a revoked session ({@see AuthenticateSession}), and an
 * {@see AuthenticationException} thrown by hand.
 */
final class GuestRedirect
{
    public static function register(): void
    {
        $resolve = static fn (Request $request): string => self::url($request);

        Authenticate::redirectUsing($resolve);
        AuthenticateSession::redirectUsing($resolve);
        AuthenticationException::redirectUsing($resolve);
    }

    public static function url(Request $request): string
    {
        foreach (Panels::all() as $panel) {
            if (self::owns($panel, $request)) {
                return route($panel->loginRoute());
            }
        }

        return route('login');
    }

    private static function owns(Panel $panel, Request $request): bool
    {
        return $request->is($panel->value, $panel->value.'/*');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;
use App\Support\Auth\SignInCodeStep;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user of a password-then-code panel is signed in only after the code: the
 * code step marks the session it signs in. Any other session or remember
 * cookie for such a user (one that predates the panel's method, say) is
 * signed out. A remember cookie is trusted because only the code step issues
 * one, and a change of role rotates the user's `remember_token`, which voids
 * the older cookies. Impersonation skips it: "login as" never asks for the
 * target's code.
 */
final readonly class EnsureSignInCode
{
    public function __construct(private SignInCodeStep $step) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || ! $request->hasSession()
            || ! $user->loginMethod()->needsCodeAfterPassword()
            || $user->isImpersonated()
            || $this->step->hasPassed($user, $request->session())) {
            return $next($request);
        }

        // The cookie only rebuilds the user on this one request, so the session
        // has to carry the pass forward or the next request signs the user out.
        if (Auth::guard('web')->viaRemember()) {
            $this->step->markPassed($user, $request->session());

            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            throw ApiException::of(FoundationApiError::Unauthenticated);
        }

        return to_route('login');
    }
}

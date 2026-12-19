<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;

/**
 * `password.confirm` for an app whose pages write through Inertia.
 *
 * The parent redirects a stale request to the confirm screen and remembers the
 * URL as `url.intended`. For a POST that is a dead end: after confirming, the
 * browser would GET a write-only URL and the action is lost. An Inertia write
 * gets a 423 instead, and the client asks for the password in a dialog and
 * replays the request from its own memory, so the payload is never stored
 * server-side. Page loads and plain form posts keep the redirect.
 */
final class RequirePasswordForInertia extends RequirePassword
{
    /**
     * @param  string|null  $redirectToRoute
     * @param  string|int|null  $passwordTimeoutSeconds
     */
    public function handle($request, Closure $next, $redirectToRoute = null, $passwordTimeoutSeconds = null)
    {
        // The container builds this class without the framework's configured timeout, so the parent would fall back to three hours.
        $passwordTimeoutSeconds ??= config('auth.password_timeout');

        // Live validation writes nothing, and `precognitive` has already
        // stopped the request before the controller, so it needs no step-up.
        if ($request->isPrecognitive()) {
            return $next($request);
        }

        if ($request->headers->has('X-Inertia')
            && ! $request->isMethodSafe()
            && $this->shouldConfirmPassword($request, $passwordTimeoutSeconds)) {
            return $this->responseFactory->json([
                'message' => 'Password confirmation required.',
                'confirm' => true,
                // A user whose panel has no password confirms with an emailed code.
                'mode' => $request->user()?->loginMethod()->usesPassword() === false ? 'code' : 'password',
            ], 423);
        }

        return parent::handle($request, $next, $redirectToRoute, $passwordTimeoutSeconds);
    }
}

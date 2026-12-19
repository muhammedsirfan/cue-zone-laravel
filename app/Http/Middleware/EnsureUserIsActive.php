<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Lab404\Impersonate\Services\ImpersonateManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revokes the session of a user who was disabled after they logged in.
 *
 * Rejecting disabled accounts at login only covers new sessions; without this
 * an admin flipping the status switch would not evict anyone already signed in.
 * Runs on every authenticated request so the switch takes effect immediately.
 *
 * An impersonated session is judged by its IMPERSONATOR, not by the target: the
 * real actor is the admin who started it, so leaving it alone let an admin
 * disabled mid-impersonation keep acting as the target until the session expired.
 */
final class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isImpersonated()) {
            return $this->impersonatorIsActive()
                ? $next($request)
                : $this->evict($request);
        }

        return $user->isAccountActive()
            ? $next($request)
            : $this->evict($request);
    }

    /**
     * An unresolvable impersonator (soft-deleted, or no id in the session at all)
     * counts as inactive: the session's real actor cannot be vouched for.
     */
    private function impersonatorIsActive(): bool
    {
        $impersonatorId = app(ImpersonateManager::class)->getImpersonatorId();
        if ($impersonatorId === null) {
            return false;
        }
        $impersonator = User::query()->find($impersonatorId);

        return $impersonator !== null && $impersonator->isAccountActive();
    }

    /**
     * End the impersonation and drop the session, so a session whose real actor
     * is gone cannot linger as somebody else.
     */
    private function evict(Request $request): Response
    {
        if ($request->user()?->isImpersonated()) {
            app(ImpersonateManager::class)->clear();
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(Response::HTTP_UNAUTHORIZED, 'Your account has been disabled.');
        }

        return to_route('login')->withErrors([
            'email' => 'Your account has been disabled.',
        ]);
    }
}

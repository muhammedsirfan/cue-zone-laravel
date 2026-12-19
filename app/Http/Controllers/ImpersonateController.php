<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\Toast;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Lab404\Impersonate\Services\ImpersonateManager;

/**
 * Role-hierarchy impersonation ("login as"). Any authenticated user may
 * impersonate a lower-ranked user they are allowed to reach — the rules live in
 * {@see User::canImpersonateUser()}. Routes are unprefixed and shared
 * across panels (like logout), since impersonation crosses panel boundaries.
 *
 * Both actions regenerate the session. lab404's `quietLogin`/`quietLogout`
 * swap the authenticated user without going through `SessionGuard::login()`,
 * so they never call `session()->migrate()` — the identity behind the session
 * changes while the session id and CSRF token stay put. Regenerating here keeps
 * an identity switch from being replayable on the previous session id.
 */
final class ImpersonateController extends Controller
{
    public function start(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor->canImpersonateUser($user), 403);

        // `take()` swallows internal exceptions and returns false; without this
        // a failure would redirect into the target's panel while still
        // authenticated as the actor, surfacing as an unexplained 403.
        abort_unless($actor->impersonate($user), 403);

        $this->forgetPasswordConfirmation($request);

        $request->session()->regenerate();

        Toast::info("You are now impersonating {$user->name}.");

        return to_route($user->homeRoute());
    }

    public function leave(Request $request): RedirectResponse
    {
        if (! $request->user()->isImpersonated()) {
            return to_route($request->user()->homeRoute());
        }

        // `leave()` swallows its own exceptions and returns false WITHOUT running
        // its own `clear()`, so the impersonation keys survive a failure — most
        // realistically when the impersonator's own account was soft-deleted
        // mid-session, since the provider's lookup applies the soft-delete scope.
        //
        // A 403 here would strand the session authenticated as the target with no
        // way back. The only safe terminal state for a session whose identity we
        // can no longer resolve is to end it.
        if (! $request->user()->leaveImpersonation()) {
            return $this->abandonSession($request);
        }

        $this->forgetPasswordConfirmation($request);

        $request->session()->regenerate();

        // Drop the impersonated user's cached pages so the impersonator cannot
        // navigate back into them once the session has ended.
        Inertia::clearHistory();

        Toast::success('Returned to your account.');

        return to_route(Auth::user()->homeRoute());
    }

    /**
     * End a session whose identity can no longer be resolved.
     */
    private function abandonSession(Request $request): RedirectResponse
    {
        app(ImpersonateManager::class)->clear();

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Inertia::clearHistory();

        Toast::warning('Your impersonation session could not be ended cleanly, so you have been signed out.');

        return to_route('login');
    }

    /**
     * Clear the step-up stamp across an identity switch.
     *
     * `password.confirm` proves the CURRENT identity knows their password. The
     * stamp lives in session data, and lab404 swaps the authenticated user
     * without touching it — while `regenerate()` migrates the store rather than
     * emptying it. So the impersonated session arrived already "confirmed",
     * letting the impersonator reach every step-up-gated write as the target
     * without ever knowing that person's password, and the flag survived back
     * out again on leave.
     */
    private function forgetPasswordConfirmation(Request $request): void
    {
        $request->session()->forget('auth.password_confirmed_at');
    }
}

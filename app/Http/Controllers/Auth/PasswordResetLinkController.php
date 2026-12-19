<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordResetLinkRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Forgot password" — step one of the self-service reset. Emails a signed reset
 * link via the `users` password broker (see config/auth.php). Step two lives in
 * {@see NewPasswordController}.
 */
final class PasswordResetLinkController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Send a reset link to the given email.
     *
     * Nothing is sent when the address belongs to an admin-panel user — their
     * passwords are set from the users module instead — or to a user whose panel
     * signs in with an emailed code ({@see User::canResetPasswordByEmail()}).
     *
     * The response is deliberately identical whether or not the address exists
     * (or is eligible), so this endpoint cannot be used to enumerate registered
     * users. The lookup, the token and the mail run after the response, so a real
     * address does not answer later than an unknown one.
     */
    public function store(PasswordResetLinkRequest $request): RedirectResponse
    {
        $email = $request->string('email')->toString();

        defer(static function () use ($email): void {
            if (User::query()->where('email', $email)->first()?->canResetPasswordByEmail() === true) {
                Password::sendResetLink(['email' => $email]);
            }
        });

        return back()->with(
            'status',
            'If that email address is registered, a password reset link is on its way.'
        );
    }
}

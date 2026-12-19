<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\NewPasswordRequest;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Reset password" — step two of the self-service reset, reached through the
 * emailed link produced by {@see PasswordResetLinkController}.
 */
final class NewPasswordController extends Controller
{
    /**
     * Show the reset form for a token from the emailed link.
     */
    public function create(Request $request, string $token): Response
    {
        return Inertia::render('auth/reset-password', [
            'email' => $request->string('email')->value(),
            'token' => $token,
        ]);
    }

    /**
     * Consume the token and set the new password.
     *
     * @throws ValidationException
     */
    public function store(NewPasswordRequest $request): RedirectResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Rotating `remember_token` kills remember-me cookies; the
                // sessions themselves are evicted by AuthenticateSession, which
                // compares each one's stored password hash against the user's
                // current one and logs out the mismatches. A reset is what
                // someone does when they believe an account is compromised, so
                // both halves have to happen.

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages([
                // An unknown address must be indistinguishable from a bad token,
                // or this endpoint enumerates the users table.
                'email' => [__($status === Password::INVALID_USER ? Password::INVALID_TOKEN : $status)],
            ]);
        }

        Toast::success('Your password has been reset. You can now log in.');

        return to_route('login');
    }
}

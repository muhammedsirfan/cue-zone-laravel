<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SignInCodeRequest;
use App\Support\Api\ApiException;
use App\Support\Auth\SignInCodeStep;
use App\Support\Otp\OtpService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The code step after a password, for a panel that wants both. The visitor is
 * not signed in yet: every action here works from the account the password
 * step recorded in the session, so it exposes nothing but a masked address.
 */
final class SignInCodeController extends Controller
{
    public function show(Request $request, SignInCodeStep $step): Response|RedirectResponse
    {
        $user = $step->pendingUser($request->session());

        if (! $user instanceof \App\Models\User) {
            return to_route('login');
        }

        return Inertia::render('auth/sign-in-code', [
            'email' => OtpChannelEnum::Email->mask($user->email),
            'sendError' => $request->session()->pull(SignInCodeStep::SEND_ERROR_KEY),
        ]);
    }

    public function store(SignInCodeRequest $request, OtpService $otp, SignInCodeStep $step): RedirectResponse
    {
        $user = $step->pendingUser($request->session());

        if (! $user instanceof \App\Models\User) {
            return to_route('login');
        }

        $result = $otp->verify(OtpPurposeEnum::SignInStep, OtpChannelEnum::Email, $user->email, $request->string('code')->toString());

        if (! $result->verified()) {
            event(new Failed(Auth::getDefaultDriver(), $user, ['email' => $user->email]));

            throw ValidationException::withMessages([
                'code' => ApiException::of($result->error ?? FoundationApiError::OtpInvalid)->getMessage(),
            ]);
        }

        $step->complete($user, $request->session());

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    public function resend(Request $request, SignInCodeStep $step): RedirectResponse
    {
        $user = $step->pendingUser($request->session());

        if (! $user instanceof \App\Models\User) {
            return to_route('login');
        }

        $error = $step->send($user);

        if ($error instanceof ApiException) {
            Toast::error($error->getMessage());

            return back();
        }

        Toast::success(__('ui.auth.sign_in_code.resent'));

        return back();
    }
}

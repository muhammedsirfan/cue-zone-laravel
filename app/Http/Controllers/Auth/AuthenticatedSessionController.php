<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Auth\SignInCodeStep;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Panels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request') && config('security.staff_password_reset'),
            'status' => $request->session()->get('status'),
            'captcha' => CaptchaSettings::widget(CaptchaSettings::STAFF),
            'codeSignIn' => Panels::signInWithCode(),
        ]);
    }

    public function store(LoginRequest $request, SignInCodeStep $step): RedirectResponse
    {
        $user = $request->validateCredentials();

        if ($user->loginMethod()->needsCodeAfterPassword()) {
            $request->session()->regenerate();
            $step->begin($user, $request->boolean('remember'), $request->session());

            return to_route('sign-in-code.show');
        }

        Auth::login($user, request()->boolean('remember'));

        request()->session()->regenerate();

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Invalidating the session does not touch the history state Inertia
        // cached in the browser, so without this the Back button would still
        // re-render the logged-out user's pages from local data.
        Inertia::clearHistory();

        return redirect('/');
    }
}

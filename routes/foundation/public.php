<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\CodeSignInController;
use App\Http\Controllers\Auth\CustomerPasswordResetPageController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SignInCodeController;
use App\Http\Controllers\CustomerUnsubscribeController;
use App\Http\Controllers\NotificationUnsubscribeController;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Panels;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    // Authenticated users go straight to their panel home instead of the login page.
    if ($request->user() !== null) {
        return to_route($request->user()->homeRoute());
    }

    return Inertia::render('auth/login', [
        'canResetPassword' => Route::has('password.request') && config('security.staff_password_reset'),
        'status' => $request->session()->get('status'),
        'captcha' => CaptchaSettings::widget(CaptchaSettings::STAFF),
        'codeSignIn' => Panels::signInWithCode(),
    ]);
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    // Passwordless sign-in for a panel whose users get an emailed code. The
    // send step answers every address alike (see CodeSignInController).
    Route::get('login/code', [CodeSignInController::class, 'create'])->name('login.code');

    Route::post('login/code', [CodeSignInController::class, 'send'])
        ->middleware('throttle:password-reset')
        ->name('login.code.send');

    Route::post('login/code/verify', [CodeSignInController::class, 'verify'])
        ->middleware('throttle:login')
        ->name('login.code.verify');

    // The code step after a password, for a panel that wants both. Nobody is
    // signed in yet; the store route is precognitive so live validation never
    // spends the code.
    Route::get('sign-in-code', [SignInCodeController::class, 'show'])->name('sign-in-code.show');
    Route::post('sign-in-code', [SignInCodeController::class, 'store'])
        ->middleware(['precognitive', 'throttle:login'])
        ->name('sign-in-code.store');
    Route::post('sign-in-code/resend', [SignInCodeController::class, 'resend'])
        ->middleware('throttle:password-reset')
        ->name('sign-in-code.resend');

    // Self-service password reset. Users are admin-provisioned, so this is the
    // only unauthenticated surface besides login — both send steps are
    // throttled, and `store` below never reveals whether an email is registered.
    // A project that resets staff passwords by hand turns it off with
    // `security.staff_password_reset`, which 404s all four routes.
    Route::middleware('staff.reset')->group(function (): void {
        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
            ->name('password.request');

        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:password-reset')
            ->name('password.email');

        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
            ->name('password.reset');

        Route::post('reset-password', [NewPasswordController::class, 'store'])
            ->middleware('throttle:password-reset')
            ->name('password.store');
    });
});

// The page a customer's reset email opens (the mobile app has no web view for
// it). Outside `guest`: a staff member signed in on the same browser must still
// be able to help a customer reset their password.
Route::get('customer/reset-password/{token}', [CustomerPasswordResetPageController::class, 'show'])
    ->name('customer.password.reset');

Route::post('customer/reset-password', [CustomerPasswordResetPageController::class, 'store'])
    ->middleware('throttle:password-reset')
    ->name('customer.password.store');

// Unsubscribe from campaign email. Deliberately outside `guest` as well as
// `auth`: a signed-in reader clicking the link in their inbox must be able to
// unsubscribe without being bounced to their dashboard first. A GET only shows
// a confirmation; the POST opts out, so a mail scanner opening the link changes
// nothing. The POST is also what a mail client's one-click header sends, so it
// alone skips the CSRF check (a mail client has no session): the signature is its authorisation.
Route::middleware(['throttle:unsubscribe', 'signed'])
    ->prefix('notifications/unsubscribe')
    ->group(function (): void {
        Route::get('customer/{customer}/{channel}/{category}', [CustomerUnsubscribeController::class, 'show'])
            ->whereUuid('customer')
            ->name('customer.notifications.unsubscribe');
        Route::post('customer/{customer}/{channel}/{category}', [CustomerUnsubscribeController::class, 'store'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->whereUuid('customer')
            ->name('customer.notifications.unsubscribe.store');

        Route::get('{user}/{channel}/{category}', [NotificationUnsubscribeController::class, 'show'])
            ->whereUuid('user')
            ->name('notifications.unsubscribe');
        Route::post('{user}/{channel}/{category}', [NotificationUnsubscribeController::class, 'store'])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->whereUuid('user')
            ->name('notifications.unsubscribe.store');
    });

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiException;
use App\Support\Otp\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Password confirmation ("step-up") for sensitive actions.
 *
 * Routes carrying `password.confirm` ({@see \App\Http\Middleware\RequirePasswordForInertia})
 * redirect a page load here when the password has not been confirmed recently;
 * an Inertia write gets a 423 instead and the step-up dialog confirms through
 * the JSON branch of `store()`. `passwordConfirmed()` stamps the session, and
 * the middleware then lets requests through for the configured window.
 *
 * A user whose panel has no password confirms with an emailed code instead
 * (`sendCode()` then `store()`), whatever hash is stored for them.
 *
 * Deliberately hand-rolled rather than pulled from Fortify: Fortify registers
 * `POST /login` and `POST /logout` unconditionally, which collide with this
 * app's own auth routes, so it would have to be installed with
 * `Fortify::ignoreRoutes()` and these routes registered by hand anyway.
 */
final class ConfirmablePasswordController extends Controller
{
    public function show(Request $request): Response
    {
        $byCode = $this->confirmsByCode($request);

        return Inertia::render('auth/confirm-password', [
            'mode' => $byCode ? 'code' : 'password',
            'email' => $byCode ? OtpChannelEnum::Email->mask($request->user()->email) : null,
        ]);
    }

    /** Mails the code a user with no password confirms with. */
    public function sendCode(Request $request, OtpService $otp): RedirectResponse|JsonResponse|HttpResponse
    {
        abort_unless($this->confirmsByCode($request), 403);

        try {
            $otp->send(OtpPurposeEnum::ConfirmAction, OtpChannelEnum::Email, $request->user()->email);
        } catch (ApiException $exception) {
            return $this->refuse($request, ValidationException::withMessages(['code' => $exception->getMessage()]));
        }

        return $request->expectsJson() ? response()->noContent() : back();
    }

    /**
     * Confirm the user's password. A JSON caller (the step-up dialog) gets 204
     * and replays its own request; a form post continues to the intended URL.
     */
    public function store(Request $request, OtpService $otp): RedirectResponse|JsonResponse|HttpResponse
    {
        try {
            if ($this->confirmsByCode($request)) {
                $this->checkCode($request, $otp);
            } else {
                $this->checkPassword($request);
            }
        } catch (ValidationException $exception) {
            return $this->refuse($request, $exception);
        }

        $request->session()->passwordConfirmed();

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return redirect()->intended(route($request->user()->homeRoute()));
    }

    /** A user whose panel has no password confirms with a code, whatever hash is stored. */
    private function confirmsByCode(Request $request): bool
    {
        return ! $request->user()->loginMethod()->usesPassword();
    }

    /** @throws ValidationException */
    private function checkPassword(Request $request): void
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($request->string('password')->value(), $request->user()->password)) {
            throw ValidationException::withMessages([
                'password' => __('auth.password'),
            ]);
        }
    }

    /** @throws ValidationException */
    private function checkCode(Request $request, OtpService $otp): void
    {
        $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $result = $otp->verify(OtpPurposeEnum::ConfirmAction, OtpChannelEnum::Email, $request->user()->email, $request->string('code')->toString());

        if (! $result->verified()) {
            throw ValidationException::withMessages([
                'code' => ApiException::of($result->error ?? FoundationApiError::OtpInvalid)->getMessage(),
            ]);
        }
    }

    /** @throws ValidationException */
    private function refuse(Request $request, ValidationException $exception): JsonResponse
    {
        // bootstrap/app.php renders JSON only for api/*, internal/* and Precognition, so the dialog's request would get a redirect.
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => $exception->errors(),
            ], 422);
        }

        throw $exception;
    }
}

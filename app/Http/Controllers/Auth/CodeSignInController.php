<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\FoundationApiError;
use App\Enums\OtpChannelEnum;
use App\Enums\OtpPurposeEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SendSignInCodeRequest;
use App\Http\Requests\Auth\VerifySignInCodeRequest;
use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Otp\OtpService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Sign-in for a panel whose users have no password: an email step, then a code
 * step. An address that cannot sign in this way (unknown, disabled, or on a
 * panel with another method) is sent a code that is never mailed, so every
 * answer, cooldown and cap is the same as for a real account.
 */
final class CodeSignInController extends Controller
{
    private const string EMAIL_KEY = 'login_code.email';

    private const string RESEND_KEY = 'login_code.resend_at';

    public function create(Request $request): Response
    {
        if ($request->boolean('change')) {
            $request->session()->forget([self::EMAIL_KEY, self::RESEND_KEY]);
        }

        return Inertia::render('auth/login-code', [
            'email' => $request->session()->get(self::EMAIL_KEY),
            'resendAvailableAt' => $request->session()->get(self::RESEND_KEY),
            'captcha' => CaptchaSettings::widget(CaptchaSettings::OTP),
        ]);
    }

    public function send(SendSignInCodeRequest $request, OtpService $otp): RedirectResponse
    {
        $email = OtpChannelEnum::Email->normalise($request->string('email')->toString());

        try {
            $sent = $otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $email, deliver: $this->eligibleUser($email) instanceof User);
        } catch (ApiException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->put(self::EMAIL_KEY, $email);
        $request->session()->put(self::RESEND_KEY, $sent->resendAvailableAt->toIso8601String());

        return to_route('login.code');
    }

    public function verify(VerifySignInCodeRequest $request, OtpService $otp): RedirectResponse
    {
        $email = OtpChannelEnum::Email->normalise($request->string('email')->toString());
        $user = $this->eligibleUser($email);
        $result = $otp->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Email, $email, $request->string('code')->toString());

        if (! $result->verified() || ! $user instanceof User) {
            event(new Failed(Auth::getDefaultDriver(), $user, ['email' => $email]));

            throw ValidationException::withMessages([
                'code' => ApiException::of($result->error ?? FoundationApiError::OtpInvalid)->getMessage(),
            ]);
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->forget([self::EMAIL_KEY, self::RESEND_KEY]);
        $request->session()->regenerate();

        return redirect()->intended(route($user->homeRoute(), absolute: false));
    }

    private function eligibleUser(string $email): ?User
    {
        $user = User::query()->where('email', $email)->first();

        return $user?->isAccountActive() === true && $user->loginMethod()->signsInWithCode() ? $user : null;
    }
}

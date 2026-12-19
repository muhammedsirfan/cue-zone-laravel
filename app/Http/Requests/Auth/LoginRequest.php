<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\StatusEnum;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ThrottlesLogins;
use App\Models\User;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Captcha\CaptchaVerdict;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends BaseFormRequest
{
    use ThrottlesLogins;

    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'captcha_token' => ['nullable', 'string'],
            'captcha_key' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Validate the request's credentials and return the user without logging them in.
     *
     * @throws ValidationException
     */
    public function validateCredentials(): User
    {
        /** @var User */
        return $this->authenticateCredentials();
    }

    protected function credentialProvider(): UserProvider
    {
        return Auth::getProvider();
    }

    protected function isEnabled(Authenticatable $user): bool
    {
        return $user instanceof User && $user->status === StatusEnum::Enabled->value && $user->vendorAllowsSignIn();
    }

    protected function acceptsPassword(?Authenticatable $user): bool
    {
        // The method comes from the user's roles; an unknown email reads the same
        // roles of a user that does not exist.
        $method = ($user instanceof User ? $user : (new User)->forceFill(['id' => 0]))->loginMethod();

        return $user instanceof User && $method->usesPassword();
    }

    protected function guardName(): string
    {
        return Auth::getDefaultDriver();
    }

    protected function captchaPopulation(): string
    {
        return CaptchaSettings::STAFF;
    }

    protected function refuseCaptcha(CaptchaVerdict $verdict): never
    {
        throw ValidationException::withMessages([
            'captcha' => $verdict === CaptchaVerdict::Missing ? __('ui.captcha.required') : __('ui.captcha.failed'),
        ]);
    }

    protected function failWithCaptchaRequired(): never
    {
        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
            'captcha' => __('ui.captcha.required'),
        ]);
    }
}

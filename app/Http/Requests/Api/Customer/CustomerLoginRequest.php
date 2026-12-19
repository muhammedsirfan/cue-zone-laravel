<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\ThrottlesLogins;
use App\Models\Customer;
use App\Support\Captcha\CaptchaSettings;
use App\Support\Captcha\CaptchaVerdict;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CustomerLoginRequest extends BaseFormRequest
{
    use ThrottlesLogins;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
            'captcha_token' => ['nullable', 'string'],
            'captcha_key' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function validateCredentials(): Customer
    {
        /** @var Customer */
        return $this->authenticateCredentials();
    }

    protected function credentialProvider(): UserProvider
    {
        return Auth::createUserProvider('customers')
            ?? throw new RuntimeException('The [customers] auth provider is not configured.');
    }

    protected function isEnabled(Authenticatable $user): bool
    {
        return $user instanceof Customer && $user->isActive();
    }

    protected function guardName(): string
    {
        return 'customers';
    }

    protected function throttleKeyPrefix(): string
    {
        return 'customer|';
    }

    protected function captchaPopulation(): string
    {
        return CaptchaSettings::CUSTOMER;
    }

    protected function refuseCaptcha(CaptchaVerdict $verdict): never
    {
        throw CaptchaSettings::refusal(CaptchaSettings::CUSTOMER, $verdict);
    }

    protected function failWithCaptchaRequired(): never
    {
        throw CaptchaSettings::refusal(CaptchaSettings::CUSTOMER, CaptchaVerdict::Missing);
    }
}

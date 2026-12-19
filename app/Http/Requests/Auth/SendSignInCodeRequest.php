<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\FoundationApiError;
use App\Http\Requests\BaseFormRequest;
use App\Support\Api\ApiException;
use App\Support\Captcha\OtpRequestGate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

final class SendSignInCodeRequest extends BaseFormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'captcha_token' => ['nullable', 'string'],
            'captcha_key' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Counted for every address alike, so an unknown email meets the CAPTCHA at
     * the same request as a real one.
     */
    protected function passedValidation(): void
    {
        try {
            app(OtpRequestGate::class)->check($this);
        } catch (ApiException $exception) {
            $field = $exception->errorCode() === FoundationApiError::CaptchaRequired ? 'captcha' : 'email';

            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}

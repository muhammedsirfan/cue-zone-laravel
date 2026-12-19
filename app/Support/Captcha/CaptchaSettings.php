<?php

declare(strict_types=1);

namespace App\Support\Captcha;

use App\Contracts\CaptchaVerifier;
use App\Enums\FoundationApiError;
use App\Support\Api\ApiException;

/** Whether a sign-in population asks for a CAPTCHA, and what the client needs to render one. */
final class CaptchaSettings
{
    public const string STAFF = 'staff';

    public const string CUSTOMER = 'customer';

    public const string OTP = 'otp';

    public static function enabledFor(string $population): bool
    {
        return (bool) config("captcha.{$population}") && ! app(CaptchaVerifier::class) instanceof NullCaptcha;
    }

    /** The action a token must be solved for, so a staff token cannot open the customer login. */
    public static function action(string $population): string
    {
        return $population === self::OTP ? 'otp_request' : "{$population}_login";
    }

    /** The `captcha_required` error an API client answers by solving the widget and retrying. */
    public static function refusal(string $population, CaptchaVerdict $verdict): ApiException
    {
        return ApiException::of(FoundationApiError::CaptchaRequired, [
            'reason' => $verdict->value,
            ...self::widget($population),
        ]);
    }

    /** @return array{driver: string, site_key: string|null, action: string}|null */
    public static function widget(string $population): ?array
    {
        if (! self::enabledFor($population)) {
            return null;
        }

        return [
            'driver' => (string) config('captcha.driver'),
            'site_key' => config('captcha.site_key') ?: null,
            'action' => self::action($population),
        ];
    }
}

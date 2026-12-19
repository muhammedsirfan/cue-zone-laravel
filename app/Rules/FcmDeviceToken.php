<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A device identifies itself to FCM by either a registration token (64 to 4096
 * characters) or, from firebase_messaging 17, a Firebase Installation ID: exactly
 * 22 characters of base64url. FCM HTTP v1 accepts both in `message.token`.
 */
final class FcmDeviceToken implements ValidationRule
{
    public const int MIN_REGISTRATION_LENGTH = 64;

    public const int MAX_LENGTH = 4096;

    public const string INSTALLATION_ID_PATTERN = '/^[A-Za-z0-9_-]{22}$/D';

    public static function isInstallationId(string $token): bool
    {
        return preg_match(self::INSTALLATION_ID_PATTERN, $token) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $length = mb_strlen($value);

        if (self::isInstallationId($value)
            || ($length >= self::MIN_REGISTRATION_LENGTH && $length <= self::MAX_LENGTH)) {
            return;
        }

        $fail(__('The :attribute field must be a Firebase registration token or installation ID.'));
    }
}

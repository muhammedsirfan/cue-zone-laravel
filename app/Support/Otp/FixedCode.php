<?php

declare(strict_types=1);

namespace App\Support\Otp;

use App\Enums\OtpChannelEnum;

/**
 * `OTP_FIXED_CODE` stands in for the random code of an SMS to a test number, so
 * local work needs no gateway. It applies only in local, testing and
 * development, and only to a destination listed in `OTP_FIXED_CODE_DESTINATIONS`;
 * every other destination, and email, gets a random code.
 */
final class FixedCode
{
    /** Staging is left out: a fixed code there is a shared secret on a server people can reach. */
    private const array ENVIRONMENTS = ['local', 'testing', 'development'];

    /** The `+` and eight digits. */
    private const int MIN_PREFIX_LENGTH = 9;

    public static function for(OtpChannelEnum $channel, string $destination): ?string
    {
        $code = config('security.otp.fixed_code');

        if ($channel !== OtpChannelEnum::Sms || ! is_string($code) || preg_match('/^\d{6}$/D', $code) !== 1) {
            return null;
        }

        if (! app()->environment(self::ENVIRONMENTS)) {
            return null;
        }

        return array_any(self::listed(), static fn (string $entry): bool => $destination === $entry || (mb_strlen($entry) >= self::MIN_PREFIX_LENGTH && str_starts_with($destination, $entry))) ? $code : null;
    }

    /**
     * An entry is a whole number or a prefix of at least eight digits after the
     * `+`: a shorter prefix would match numbers nobody meant to list.
     *
     * @return list<string>
     */
    private static function listed(): array
    {
        $listed = config('security.otp.fixed_code_destinations');
        $prefixes = array_map(
            OtpChannelEnum::Sms->normalise(...),
            explode(',', is_string($listed) ? $listed : ''),
        );

        return array_values(array_filter($prefixes, static fn (string $entry): bool => preg_match('/^\+[1-9]\d{6,14}$/', $entry) === 1));
    }
}

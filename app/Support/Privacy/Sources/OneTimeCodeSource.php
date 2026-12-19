<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesCustomerData;
use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Enums\OtpChannelEnum;
use App\Models\Customer;
use App\Models\OneTimeCode;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * The `one_time_codes` table, keyed by an HMAC of the address a code was sent
 * to, so the address on the subject's row is what finds them. Erasure has to run
 * before that address is overwritten; both erasers guarantee the order.
 *
 * Nothing to export: the table holds hashes and no information about the person.
 * A project that sends codes to a phone number deletes those through
 * {@see \App\Support\Otp\OtpService::unlock()} in its own eraser.
 */
final class OneTimeCodeSource implements ErasesCustomerData, ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'one_time_codes';
    }

    public static function customerDataLabel(): string
    {
        return 'one_time_codes';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->count();
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->delete();
    }

    public static function countCustomerData(Customer $customer): int
    {
        return self::query($customer)->count();
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        return self::query($customer)->delete();
    }

    /** @return Builder<OneTimeCode> */
    private static function query(PersonalDataSubject $subject): Builder
    {
        if (! $subject instanceof User && ! $subject instanceof Customer) {
            throw new RuntimeException('One-time codes are keyed by the address on the user or customer record.');
        }

        return OneTimeCode::query()->whereIn('identifier_hash', OneTimeCode::identifierHashes(OtpChannelEnum::Email, (string) $subject->email));
    }
}

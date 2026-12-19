<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The `password_reset_tokens` table, which is keyed BY the email address — so
 * the primary key is itself the personal data.
 *
 * Erasure must run before the user's address is overwritten, or there is nothing
 * left to match on. {@see \App\Support\Privacy\UserEraser} guarantees that order.
 */
final class PasswordResetTokenSource implements ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'password_reset_tokens';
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

    /** @return \Illuminate\Database\Query\Builder */
    private static function query(PersonalDataSubject $subject)
    {
        if (! $subject instanceof User) {
            throw new RuntimeException('Password reset tokens are keyed by email and need the user record.');
        }

        return DB::table('password_reset_tokens')->where('email', $subject->email);
    }
}

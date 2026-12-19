<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The `sessions` table: IP, user agent and an unencrypted payload holding the
 * whole session. No model, so the contract is satisfied directly.
 */
final class SessionSource implements ErasesPersonalData, ExportsPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'sessions';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;
    }

    /** @return iterable<int, array<string, mixed>> */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        // `payload` is deliberately absent: it is the session's own serialised
        // state, not information about the person.
        $rows = self::query($subject)
            ->select(['ip_address', 'user_agent', 'last_activity'])
            ->cursor();

        foreach ($rows as $row) {
            yield (array) $row;
        }
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->count();
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        return self::query($subject)->delete();
    }

    /**
     * `sessions.user_id` has no accompanying type column, so it only means
     * anything for the guard's own user model. A project adding a separate
     * customers table must not have customer 5 match staff member 5.
     *
     * @return \Illuminate\Database\Query\Builder
     */
    private static function query(PersonalDataSubject $subject)
    {
        if (! $subject instanceof User) {
            throw new RuntimeException('The sessions table is keyed to the authenticated user model.');
        }

        return DB::table('sessions')->where('user_id', $subject->getKey());
    }
}

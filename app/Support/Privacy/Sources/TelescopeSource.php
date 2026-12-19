<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Telescope's recorded entries.
 *
 * Debugging exhaust, but exhaust that quotes the subject: a `query` entry holds
 * the SQL and its bindings, a `request` entry the payload. Erasing a user left
 * their name and address readable there — demonstrably so, over a hundred rows
 * from a single session — until the 48-hour prune caught up.
 *
 * Erase-only. An entry is not the subject's own record in any useful sense, and
 * exporting raw query logs would hand them other people's data.
 *
 * Matching is on content, because nothing links an entry to a user: Telescope's
 * tag table carries no user tag for these types. A false positive deletes one
 * row of debug exhaust that a 48-hour prune was going to remove anyway, which is
 * the right way round for this trade.
 */
final class TelescopeSource implements ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'telescope_entries';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return self::matching($subject)?->count() ?? 0;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        $query = self::matching($subject);

        if ($query === null) {
            return 0;
        }

        $uuids = $query->pluck('uuid');

        if ($uuids->isEmpty()) {
            return 0;
        }

        DB::table('telescope_entries_tags')->whereIn('entry_uuid', $uuids)->delete();

        return DB::table('telescope_entries')->whereIn('uuid', $uuids)->delete();
    }

    /** @return \Illuminate\Database\Query\Builder|null Null when Telescope is not installed. */
    private static function matching(PersonalDataSubject $subject)
    {
        if (! Schema::hasTable('telescope_entries')) {
            return null;
        }

        $user = $subject instanceof User
            ? $subject
            : throw new RuntimeException('Telescope entries are matched by the subject\'s own identifiers.');

        $needles = array_values(array_filter([
            (string) $user->email,
            (string) $user->name,
        ], static fn (string $needle): bool => mb_strlen($needle) >= 4));

        if ($needles === []) {
            return null;
        }

        return DB::table('telescope_entries')->where(function (\Illuminate\Contracts\Database\Query\Builder $query) use ($needles): void {
            foreach ($needles as $needle) {
                // `_` and `%` are LIKE wildcards and both are legal in these values.
                $query->orWhere('content', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle).'%');
            }
        });
    }
}

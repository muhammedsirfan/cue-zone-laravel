<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ExportsPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Models\User;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

/**
 * The audit trail, for an access request.
 *
 * Export-only. Erasure of this table is not a delete — {@see \App\Support\Privacy\AuditScrubber}
 * de-personalises the rows in place, because the trail keeps genuine
 * legitimate-interest value once the person is out of it.
 *
 * A copy must not disclose another person's personal data. An audit row
 * where this person changed SOMEONE ELSE's record holds that other person's data
 * in its value diff, so the diff is withheld there and only the metadata — what
 * they did, when, from where — is returned. Rows about themselves come in full.
 */
final class AuditSource implements ExportsPersonalData
{
    /** @var array<int|string, User|null> Causers already looked up for this export. */
    private static array $causers = [];

    public static function personalDataLabel(): string
    {
        return 'audit_log';
    }

    /** @return iterable<int, array<string, mixed>> */
    public static function exportPersonalData(PersonalDataSubject $subject): iterable
    {
        $morph = new User()->getMorphClass();

        $audits = Audit::query()
            ->where(function (\Illuminate\Contracts\Database\Query\Builder $query) use ($subject, $morph): void {
                $query->where(function (\Illuminate\Contracts\Database\Query\Builder $causer) use ($subject, $morph): void {
                    $causer->where('user_type', $morph)->where('user_id', $subject->getKey());
                })->orWhere(function (\Illuminate\Contracts\Database\Query\Builder $about) use ($subject, $morph): void {
                    $about->where('auditable_type', $morph)->where('auditable_id', $subject->getKey());
                });
            })
            ->orderBy('id')
            ->cursor();

        foreach ($audits as $audit) {
            $aboutThemselves = $audit->auditable_type === $morph
                && (int) $audit->auditable_id === (int) $subject->getKey();

            // The IP, user agent and URL belong to whoever ACTED, which on a row
            // about the subject is frequently an administrator — so they are only
            // the subject's own data when the subject is also the causer.
            $theyActed = $audit->user_type === $morph
                && (int) $audit->user_id === (int) $subject->getKey();

            $row = [
                'event' => $audit->event,
                'record_type' => class_basename((string) $audit->auditable_type),
                'about_you' => $aboutThemselves,
                'you_did_this' => $theyActed,
                'ip_address' => $theyActed ? $audit->ip_address : null,
                'user_agent' => $theyActed ? $audit->user_agent : null,
                // Always path-only. The query string carries `filter[search]=<email>`
                // from the datatable, and on a row about the subject that search
                // term is very often a THIRD party the admin was looking at.
                'url' => Str::before((string) $audit->url, '?'),
                'created_at' => $audit->created_at?->toIso8601String(),
            ];

            if ($aboutThemselves) {
                // The diff describes the subject's own record, so they are entitled
                // to it — except where it names whoever acted on them. An
                // impersonation row carries `impersonator_name`, so handing the
                // diff over unfiltered would disclose a colleague's identity in
                // the very response that withholds it elsewhere.
                $row['old_values'] = self::withoutCauser($audit->old_values, $theyActed ? null : $audit->user_id);
                $row['new_values'] = self::withoutCauser($audit->new_values, $theyActed ? null : $audit->user_id);
            } else {
                $row['values_withheld'] = 'Changes to another person\'s record are withheld to protect their personal data.';
            }

            yield $row;
        }
    }

    /**
     * Removes the acting user's own name and address from a diff.
     *
     * Precise rather than a key denylist: the causer is known, so their exact
     * values are what gets replaced, and a new column naming them is covered
     * without anyone remembering to add it.
     *
     * @param  array<array-key, mixed>|null  $values
     * @return array<array-key, mixed>|null
     */
    private static function withoutCauser(?array $values, int|string|null $causerId): ?array
    {
        if ($values === null || $causerId === null) {
            return $values;
        }

        $causer = self::$causers[$causerId] ??= User::withTrashed()->find($causerId);

        if (! $causer instanceof User) {
            return $values;
        }

        $identifiers = array_filter([mb_strtolower((string) $causer->name), mb_strtolower((string) $causer->email)]);

        return array_map(static function (mixed $value) use ($identifiers): mixed {
            if (is_string($value) && in_array(mb_strtolower($value), $identifiers, true)) {
                return '[withheld]';
            }

            return $value;
        }, $values);
    }
}

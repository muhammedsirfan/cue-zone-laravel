<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\NotificationCampaign;
use App\Models\User;
use RuntimeException;

/**
 * The targeting snapshot on `notification_campaigns.filters`.
 *
 * The column is stored verbatim so a campaign still records who it was aimed at
 * after the audience changes — which means it keeps a list of recipient uuids,
 * and, when the operator picked people by typing, whatever they typed into the
 * search box. That is frequently an email address.
 *
 * The campaign itself is a business record and stays; only the erased person's
 * identifiers come out of it. Erase-only: a campaign is not the person's own
 * data to receive in an access request, it merely mentions them.
 */
final class CampaignFilterSource implements ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'campaign_targeting';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return self::matching($subject)->count();
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        $user = self::user($subject);
        $changed = 0;

        foreach (self::matching($subject)->cursor() as $campaign) {
            $filters = (array) ($campaign->filters ?? []);

            if (isset($filters['user_uuids']) && is_array($filters['user_uuids'])) {
                $filters['user_uuids'] = array_values(array_filter(
                    $filters['user_uuids'],
                    static fn (mixed $uuid): bool => $uuid !== $user->uuid,
                ));
            }

            // `filters.search` is matched against name OR email, so an operator
            // picking someone normally types their NAME. Both are compared
            // exactly, so a broad search for "dan" is never mistaken for
            // "dan@example.com" or for a colleague who merely shares a fragment.
            if (isset($filters['search']) && is_string($filters['search'])) {
                $term = mb_strtolower(mb_trim($filters['search']));

                if ($term === mb_strtolower((string) $user->email) || $term === mb_strtolower((string) $user->name)) {
                    unset($filters['search']);
                }
            }

            $campaign->forceFill(['filters' => $filters])->saveQuietly();
            $changed++;
        }

        return $changed;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<NotificationCampaign> */
    private static function matching(PersonalDataSubject $subject)
    {
        $user = self::user($subject);

        return NotificationCampaign::query()
            ->withTrashed()
            ->where(function ($query) use ($user): void {
                // lower(trim()) on both sides: the erase body compares trimmed terms
                // case-insensitively, so a stricter candidate query would never hand
                // it the row an operator created by typing " Dan@Example.com".
                // The grammar compiles the JSON path per driver; MariaDB has no `->>`.
                $search = 'lower(trim('.$query->getGrammar()->wrap('filters->search').')) = ?';

                $query->whereJsonContains('filters->user_uuids', $user->uuid)
                    ->orWhereRaw($search, [mb_strtolower((string) $user->email)])
                    ->orWhereRaw($search, [mb_strtolower((string) $user->name)]);
            });
    }

    private static function user(PersonalDataSubject $subject): User
    {
        return $subject instanceof User
            ? $subject
            : throw new RuntimeException('Campaign targeting is keyed by user uuid and email.');
    }
}

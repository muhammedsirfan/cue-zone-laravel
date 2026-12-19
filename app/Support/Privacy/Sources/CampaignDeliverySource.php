<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Enums\ErasureTier;
use App\Models\CampaignChannelDelivery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * `campaign_channel_deliveries.failure_reason`.
 *
 * Everything else on the row is an aggregate counter and is not personal data.
 * This column is free text copied from the provider, and a bounce routinely
 * quotes the address it refused — so an erased person can still be named in it
 * after every other trace is gone.
 *
 * The row is ONE PER CAMPAIGN AND CHANNEL, covering the whole audience, so the
 * address is redacted out of the text rather than the column being replaced:
 * blanking it would destroy other recipients' bounce records and the diagnostic
 * detail that makes the row worth keeping.
 */
final class CampaignDeliverySource implements ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'campaign_delivery_failures';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        $pattern = self::pattern($subject);
        $matched = 0;

        foreach (self::candidates($subject)->cursor() as $delivery) {
            if (preg_match($pattern, (string) $delivery->failure_reason) === 1) {
                $matched++;
            }
        }

        return $matched;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        $pattern = self::pattern($subject);
        $redacted = 0;

        // Collected before writing: a cursor that is also being updated depends on
        // buffered queries to stay correct.
        $deliveries = self::candidates($subject)->get();

        foreach ($deliveries as $delivery) {
            $original = (string) $delivery->failure_reason;
            $cleaned = preg_replace($pattern, '[erased]', $original);

            if ($cleaned !== null && $cleaned !== $original) {
                $delivery->forceFill(['failure_reason' => $cleaned])->saveQuietly();
                $redacted++;
            }
        }

        return $redacted;
    }

    /**
     * Anchored to address boundaries, so erasing `dan@example.com` cannot redact
     * `jordan@example.com` — the same substring trap the audit scrubber guards.
     */
    private static function pattern(PersonalDataSubject $subject): string
    {
        $address = (string) self::user($subject)->email;

        if ($address === '') {
            // Otherwise the lookarounds sit back to back and match at nearly every
            // position, mangling every failure row in the table.
            throw new RuntimeException('Cannot match delivery failures for a subject with no address.');
        }

        $email = preg_quote($address, '/');

        // The trailing class deliberately excludes `.` and `_`: an SMTP diagnostic
        // routinely ends the sentence right after the address, and
        // "rejected: leaver@example.com." would otherwise never be redacted.
        // The leading class keeps them, so `alice.leaver@…` never matches `leaver@…`.
        return '/(?<![A-Za-z0-9._%+\-])'.$email.'(?![A-Za-z0-9\-])/i';
    }

    /** @return Builder<CampaignChannelDelivery> */
    private static function candidates(PersonalDataSubject $subject): Builder
    {
        // `_` and `%` are LIKE wildcards and both are legal in an address. The
        // LIKE only narrows; the regex above decides.
        $needle = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower((string) self::user($subject)->email));

        return CampaignChannelDelivery::query()
            ->whereNotNull('failure_reason')
            ->whereRaw('lower(failure_reason) like ?', ['%'.$needle.'%']);
    }

    private static function user(PersonalDataSubject $subject): User
    {
        return $subject instanceof User
            ? $subject
            : throw new RuntimeException('Delivery failures are matched by email address.');
    }
}

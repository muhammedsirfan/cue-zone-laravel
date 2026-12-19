<?php

declare(strict_types=1);

namespace App\Support\Privacy\Sources;

use App\Contracts\ErasesCustomerData;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use Illuminate\Database\Eloquent\Builder;

/**
 * The customer uuids a "specific customers" campaign keeps in
 * `notification_campaigns.filters`. The campaign is a business record and
 * stays; only the erased customer's uuid comes out of it.
 */
final class CustomerCampaignFilterSource implements ErasesCustomerData
{
    public static function customerDataLabel(): string
    {
        return 'campaign_targeting';
    }

    public static function countCustomerData(Customer $customer): int
    {
        return self::matching($customer)->count();
    }

    public static function eraseCustomerData(Customer $customer): int
    {
        $changed = 0;

        foreach (self::matching($customer)->cursor() as $campaign) {
            $filters = (array) $campaign->filters;
            $filters['customer_uuids'] = array_values(array_filter(
                (array) ($filters['customer_uuids'] ?? []),
                static fn (mixed $uuid): bool => $uuid !== $customer->uuid,
            ));

            $campaign->forceFill(['filters' => $filters])->saveQuietly();
            $changed++;
        }

        return $changed;
    }

    /** @return Builder<NotificationCampaign> */
    private static function matching(Customer $customer): Builder
    {
        return NotificationCampaign::query()
            ->withTrashed()
            ->whereJsonContains('filters->customer_uuids', $customer->uuid);
    }
}

<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Support\Privacy\Sources\CustomerCampaignFilterSource;

it('removes an erased customer\'s uuid from the campaigns that targeted them', function (): void {
    $erased = Customer::factory()->create();
    $kept = Customer::factory()->create();
    $campaign = NotificationCampaign::factory()->create([
        'audience' => CampaignAudienceEnum::CustomerList,
        'filters' => ['customer_uuids' => [$erased->uuid, $kept->uuid]],
    ]);

    expect(CustomerCampaignFilterSource::countCustomerData($erased))->toBe(1)
        ->and(CustomerCampaignFilterSource::eraseCustomerData($erased))->toBe(1)
        ->and($campaign->fresh()->filters['customer_uuids'])->toBe([$kept->uuid])
        ->and(CustomerCampaignFilterSource::eraseCustomerData($erased))->toBe(0);
});

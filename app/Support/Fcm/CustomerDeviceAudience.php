<?php

declare(strict_types=1);

namespace App\Support\Fcm;

use App\Enums\CampaignChannelEnum;
use App\Models\CustomerDevice;
use App\Models\NotificationCampaign;
use App\Support\Notifications\CustomerCampaignAudience;
use Illuminate\Database\Eloquent\Builder;

/**
 * The push channel's view of a customer campaign: the customer DEVICES it will
 * reach. Who the customer is, and whether they consent, is delegated to
 * {@see CustomerCampaignAudience}; only the device belongs here.
 */
final readonly class CustomerDeviceAudience
{
    private function __construct(
        private CustomerCampaignAudience $customers,
        private NotificationCampaign $campaign,
    ) {}

    public static function fromCampaign(NotificationCampaign $campaign): self
    {
        return new self(CustomerCampaignAudience::fromCampaign($campaign), $campaign);
    }

    /**
     * @return Builder<CustomerDevice>
     */
    public function query(): Builder
    {
        $platforms = (array) ($this->campaign->filters['platforms'] ?? []);

        return CustomerDevice::query()
            ->pushable()
            ->when($platforms !== [], fn (Builder $q) => $q->whereIn('platform', $platforms))
            ->whereHas('customer', fn (Builder $q) => $this->customers->constrain(
                $q,
                CampaignChannelEnum::Fcm,
                $this->campaign->category,
            ));
    }

    public function deviceCount(): int
    {
        return $this->query()->count();
    }
}

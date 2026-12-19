<?php

declare(strict_types=1);

namespace App\Http\Resources\Customer;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One (channel, category) switch as the customer currently has it. `locked`
 * marks a switch that cannot be turned off.
 *
 * @property-read array{channel: CampaignChannelEnum, category: NotificationCategoryEnum, enabled: bool} $resource
 */
final class NotificationPreferenceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'channel' => $this->resource['channel']->value,
            'category' => $this->resource['category']->value,
            'enabled' => (bool) $this->resource['enabled'],
            'locked' => ! $this->resource['category']->isOptOutable(),
        ];
    }
}

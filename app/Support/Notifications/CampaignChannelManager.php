<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Support\Notifications\Contracts\CampaignChannel;
use InvalidArgumentException;

/**
 * Resolves a {@see CampaignChannelEnum} to the class that delivers it.
 *
 * The map lives in `config/campaigns.php` rather than in this class, so a
 * project can register a channel from `config/project/campaigns.php` without
 * editing a foundation file. Implementations come from the container so
 * they can take their own dependencies.
 */
final class CampaignChannelManager
{
    /** @var array<string, CampaignChannel> */
    private array $resolved = [];

    public function for(CampaignChannelEnum $channel): CampaignChannel
    {
        if (isset($this->resolved[$channel->value])) {
            return $this->resolved[$channel->value];
        }

        $class = config("campaigns.channels.{$channel->value}") ?? throw new InvalidArgumentException(
            "No campaign channel is registered for [{$channel->value}].",
        );

        return $this->resolved[$channel->value] = app($class);
    }

    /**
     * Every channel a campaign could use, keyed by value. Used by the compose
     * page to report per-channel reach.
     *
     * @return array<string, CampaignChannel>
     */
    public function all(): array
    {
        $channels = [];

        foreach (CampaignChannelEnum::cases() as $case) {
            $channels[$case->value] = $this->for($case);
        }

        return $channels;
    }
}

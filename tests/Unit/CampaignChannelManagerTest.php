<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Models\NotificationCampaign;
use App\Support\Notifications\CampaignChannelManager;
use App\Support\Notifications\Channels\MailCampaignChannel;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\DeliveryResult;

// The channel map moved from a class constant into config so a project can add
// a delivery channel without editing (and therefore claiming) a foundation file.

it('resolves a channel from the configured map', function (): void {
    expect(app(CampaignChannelManager::class)->for(CampaignChannelEnum::Mail))
        ->toBeInstanceOf(MailCampaignChannel::class);
});

it('lets a project swap the class behind a channel', function (): void {
    config(['campaigns.channels.mail' => FakeCampaignChannel::class]);

    expect(app(CampaignChannelManager::class)->for(CampaignChannelEnum::Mail))
        ->toBeInstanceOf(FakeCampaignChannel::class);
});

it('fails loudly when a channel has no class registered', function (): void {
    config(['campaigns.channels' => []]);

    app(CampaignChannelManager::class)->for(CampaignChannelEnum::Mail);
})->throws(InvalidArgumentException::class);

it('reports every channel the app can deliver on', function (): void {
    $all = app(CampaignChannelManager::class)->all();

    foreach (CampaignChannelEnum::cases() as $case) {
        expect($all)->toHaveKey($case->value);
    }
});

final class FakeCampaignChannel implements CampaignChannel
{
    public function channel(): CampaignChannelEnum
    {
        return CampaignChannelEnum::Mail;
    }

    public function configurationError(): ?string
    {
        return null;
    }

    public function reachableCount(NotificationCampaign $campaign): int
    {
        return 0;
    }

    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult
    {
        return new DeliveryResult;
    }
}

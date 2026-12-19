<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\CampaignChannelEnum;
use App\Notifications\CampaignMail;
use App\Support\Notifications\CampaignDeliveryLedger;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Counts a campaign email as sent only once the transport has accepted it. The
 * failure side is {@see CampaignMail::failed()}, which the queue calls after the
 * last attempt.
 */
final class RecordCampaignMailDelivery
{
    public function handle(NotificationSent $event): void
    {
        if (! $event->notification instanceof CampaignMail || $event->channel !== 'mail') {
            return;
        }

        CampaignDeliveryLedger::delivered($event->notification->campaign, CampaignChannelEnum::Mail);
    }
}

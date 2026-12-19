<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CampaignStateEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Hands scheduled campaigns to the queue once their send time arrives.
 */
#[Description('Queue any scheduled push campaigns whose send time has arrived')]
#[Signature('push:dispatch-due')]
final class DispatchDueCampaigns extends Command
{
    public function handle(): int
    {
        $dispatched = 0;

        NotificationCampaign::query()
            ->due()
            ->orderBy('scheduled_at')
            ->limit(50)
            ->get()
            ->each(function (NotificationCampaign $campaign) use (&$dispatched): void {
                // Conditional update claims the row, so overlapping runs
                // cannot dispatch the same campaign twice.
                $claimed = NotificationCampaign::query()
                    ->whereKey($campaign->getKey())
                    ->where('state', CampaignStateEnum::Scheduled->value)
                    ->update(['state' => CampaignStateEnum::Queued->value]);

                if ($claimed !== 1) {
                    return;
                }

                SendNotificationCampaignJob::dispatch($campaign->refresh());
                $dispatched++;
            });

        $this->info("{$dispatched} campaign(s) queued.");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use Illuminate\Support\Facades\DB;

/**
 * Per-recipient bookkeeping for channels that deliver through queued jobs.
 *
 * Every update is a single atomic statement, because the campaign job and many
 * notification workers write the same row concurrently.
 */
final class CampaignDeliveryLedger
{
    public static function queued(NotificationCampaign $campaign, CampaignChannelEnum $channel, int $count): void
    {
        self::row($campaign, $channel)->increment('pending_count', $count);
    }

    public static function failedToQueue(NotificationCampaign $campaign, CampaignChannelEnum $channel, int $count): void
    {
        self::row($campaign, $channel)->toBase()->update([
            'pending_count' => DB::raw('GREATEST(CAST(pending_count AS SIGNED) - '.$count.', 0)'),
            'failed_count' => DB::raw('failed_count + '.$count),
        ]);

        self::rollUp($campaign);
    }

    /** A queued recipient who is no longer to be sent to: neither sent nor failed. */
    public static function skipped(NotificationCampaign $campaign, CampaignChannelEnum $channel): void
    {
        self::row($campaign, $channel)
            ->where('pending_count', '>', 0)
            ->toBase()
            ->update(['pending_count' => DB::raw('pending_count - 1')]);
    }

    public static function delivered(NotificationCampaign $campaign, CampaignChannelEnum $channel): void
    {
        self::settle($campaign, $channel, 'sent_count');
    }

    public static function failed(NotificationCampaign $campaign, CampaignChannelEnum $channel): void
    {
        self::settle($campaign, $channel, 'failed_count');
    }

    /**
     * Copies the delivery rows' totals onto the campaign in one statement, so
     * two concurrent settles cannot write an older sum last.
     */
    public static function rollUp(NotificationCampaign $campaign): void
    {
        $deliveries = (new CampaignChannelDelivery)->getTable();

        NotificationCampaign::query()->whereKey($campaign->id)->toBase()->update([
            'sent_count' => DB::raw("(SELECT COALESCE(SUM(sent_count), 0) FROM {$deliveries} WHERE campaign_id = ".(int) $campaign->id.')'),
            'failed_count' => DB::raw("(SELECT COALESCE(SUM(failed_count), 0) FROM {$deliveries} WHERE campaign_id = ".(int) $campaign->id.')'),
        ]);
    }

    private static function settle(NotificationCampaign $campaign, CampaignChannelEnum $channel, string $column): void
    {
        self::row($campaign, $channel)
            ->where('pending_count', '>', 0)
            ->toBase()
            ->update([
                'pending_count' => DB::raw('pending_count - 1'),
                $column => DB::raw($column.' + 1'),
            ]);

        self::rollUp($campaign);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<CampaignChannelDelivery>
     */
    private static function row(NotificationCampaign $campaign, CampaignChannelEnum $channel): \Illuminate\Database\Eloquent\Builder
    {
        return CampaignChannelDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('channel', $channel->value);
    }
}

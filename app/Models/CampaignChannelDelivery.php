<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One channel's outcome for one campaign. Split out of the campaign because a
 * multi-channel send has no single correct state: mail can succeed while push
 * fails. The `(campaign_id, channel)` unique key also makes a retry idempotent.
 *
 * No HasUuid: never route-bound, always reached through its campaign.
 *
 * @mixin IdeHelperCampaignChannelDelivery
 */
#[Fillable([
    'campaign_id',
    'channel',
    'state',
    'reachable_count',
    'sent_count',
    'failed_count',
    'pending_count',
    'resume_after_id',
    'failure_reason',
    'started_at',
    'completed_at',
])]
final class CampaignChannelDelivery extends Model
{
    /**
     * @return BelongsTo<NotificationCampaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(NotificationCampaign::class, 'campaign_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => CampaignChannelEnum::class,
            'state' => CampaignStateEnum::class,
            'reachable_count' => 'integer',
            'sent_count' => 'integer',
            'failed_count' => 'integer',
            'pending_count' => 'integer',
            'resume_after_id' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Notifications\Contracts;

use App\Enums\CampaignChannelEnum;
use App\Models\NotificationCampaign;
use App\Support\Notifications\DeliveryResult;
use Closure;

/**
 * One way of delivering a campaign.
 *
 * Implementations own their own batching rather than going through
 * `Notification::send()` uniformly: FCM multicasts ~100 tokens per HTTP request,
 * and per-recipient dispatch would collapse that into one request per user. Mail
 * stays on the notification queue (one job per recipient) and settles its
 * counts later; see {@see SettlesDeliveryLater}.
 *
 * Adding a channel means a new case on {@see CampaignChannelEnum} and a class
 * here — no schema change.
 */
interface CampaignChannel
{
    public function channel(): CampaignChannelEnum;

    /**
     * Null when this channel is ready to send, otherwise an operator-facing
     * explanation of what is missing. Returning a reason rather than a bare
     * false is what lets the campaign record *how* to fix it, instead of a
     * generic "not configured" the operator then has to go and diagnose.
     *
     * A channel that cannot send is recorded as failed on its own row; it never
     * fails the whole campaign.
     */
    public function configurationError(): ?string;

    /**
     * How many recipients this channel can actually reach — devices for push,
     * addressable users for mail. Drives the compose page's per-channel preview.
     */
    public function reachableCount(NotificationCampaign $campaign): int;

    /**
     * @param  Closure(DeliveryResult): void  $onProgress  Called after each chunk,
     *                                                     so the operator sees progress rather than one jump at the end.
     */
    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult;
}

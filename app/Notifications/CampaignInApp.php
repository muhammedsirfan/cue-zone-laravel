<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Models\NotificationCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * A campaign stored in the recipient's in-app notification list.
 *
 * Deliberately not broadcast: {@see \App\Events\CampaignStatusUpdated} already
 * carries live progress to the operator, and broadcasting to every recipient
 * would fan a single campaign out across the WebSocket server as well.
 */
final class CampaignInApp extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly NotificationCampaign $campaign) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $channel = CampaignChannelEnum::Database;

        return [
            'campaign_uuid' => $this->campaign->uuid,
            'category' => $this->campaign->category->value,
            'title' => (string) $this->campaign->valueFor($channel, 'title'),
            'body' => (string) $this->campaign->valueFor($channel, 'body'),
            'image' => $this->campaign->valueFor($channel, 'image'),
            'link' => $this->campaign->valueFor($channel, 'link'),
        ];
    }
}

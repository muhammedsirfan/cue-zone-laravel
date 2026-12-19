<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Realtime progress of a push campaign, sent to the operator who started it.
 * Broadcasts immediately so progress lands while the job is still fanning out.
 */
final class CampaignStatusUpdated extends BroadcastableEvent implements ShouldBroadcastNow
{
    /**
     * @param  array<int, array{channel: string, state: string, reachable_count: int, sent_count: int, failed_count: int, failure_reason: string|null}>  $channels
     */
    public function __construct(
        User $user,
        public readonly string $uuid,
        public readonly string $state,
        public readonly int $sentCount = 0,
        public readonly int $failedCount = 0,
        public readonly array $channels = [],
    ) {
        $this->toUser($user);
    }

    public static function for(NotificationCampaign $campaign): ?self
    {
        $creator = $campaign->creator;

        if ($creator === null) {
            return null;
        }

        return new self(
            $creator,
            $campaign->uuid,
            $campaign->state->value,
            $campaign->sent_count,
            $campaign->failed_count,
            // Per-channel, so an open campaign screen can show which channel is
            // still running rather than one undifferentiated total.
            $campaign->deliveries()->get()->map(fn (CampaignChannelDelivery $delivery): array => [
                'channel' => $delivery->channel->value,
                'state' => $delivery->state->value,
                'reachable_count' => $delivery->reachable_count,
                'sent_count' => $delivery->sent_count,
                'failed_count' => $delivery->failed_count,
                'failure_reason' => $delivery->failure_reason,
            ])->all(),
        );
    }

    public function broadcastAs(): string
    {
        return 'CampaignStatusUpdated';
    }

    /**
     * @return array{uuid: string, state: string, sent_count: int, failed_count: int, channels: array<int, array<string, mixed>>}
     */
    public function payload(): array
    {
        return [
            'uuid' => $this->uuid,
            'state' => $this->state,
            'sent_count' => $this->sentCount,
            'failed_count' => $this->failedCount,
            'channels' => $this->channels,
        ];
    }
}

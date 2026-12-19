<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Enums\CampaignChannelEnum;
use App\Models\CampaignChannelDelivery;
use App\Models\CustomerDevice;
use App\Models\NotificationCampaign;
use App\Models\UserDevice;
use App\Support\Fcm\CustomerDeviceAudience;
use App\Support\Fcm\DeviceAudience;
use App\Support\Fcm\FcmService;
use App\Support\Fcm\PushMessage;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\Notifications\DeliveryResult;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * Push, over FCM. Wraps the existing {@see FcmService} rather than replacing it:
 * multicasting ~100 tokens per request is the reason this channel does not go
 * through `Notification::send()`.
 */
final readonly class FcmCampaignChannel implements CampaignChannel
{
    public function __construct(private FcmService $fcm) {}

    public function channel(): CampaignChannelEnum
    {
        return CampaignChannelEnum::Fcm;
    }

    public function configurationError(): ?string
    {
        return $this->fcm->isEnabled()
            ? null
            : 'Push notifications are disabled. Set PUSH_ENABLED=true and configure Firebase credentials.';
    }

    public function reachableCount(NotificationCampaign $campaign): int
    {
        // Firebase fans a topic out itself, so its reach is unknowable.
        if ($campaign->audience->isTopic()) {
            return 0;
        }

        return $campaign->audience->isCustomer()
            ? CustomerDeviceAudience::fromCampaign($campaign)->deviceCount()
            : DeviceAudience::fromCampaign($campaign)->deviceCount();
    }

    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult
    {
        $message = PushMessage::fromCampaign($campaign);

        if ($campaign->audience->isTopic()) {
            // The audience classes check this for a person-list send; a topic has none,
            // so the same author check happens here before anything goes out.
            if (! CustomerCampaignAudience::authorOf($campaign)) {
                return new DeliveryResult;
            }

            return $this->fcm->sendToTopic((string) $campaign->topic, $message);
        }

        $delivery = CampaignChannelDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('channel', CampaignChannelEnum::Fcm->value)
            ->first();

        // A retry resumes where the previous attempt stopped rather than
        // re-pushing devices that already received this campaign.
        $result = new DeliveryResult(
            sent: $delivery === null ? 0 : (int) $delivery->sent_count,
            failed: $delivery === null ? 0 : (int) $delivery->failed_count,
        );

        $devices = $campaign->audience->isCustomer()
            ? CustomerDeviceAudience::fromCampaign($campaign)->query()
            : DeviceAudience::fromCampaign($campaign)->query();

        $devices
            ->select(['id', 'token'])
            ->when(
                $delivery?->resume_after_id !== null,
                fn (Builder $query) => $query->where('id', '>', $delivery->resume_after_id),
            )
            ->orderBy('id')
            ->lazyById(1000)
            ->chunk($this->chunkSize())
            ->each(function (LazyCollection $devices) use ($message, $onProgress, $delivery, &$result): void {
                /** @var LazyCollection<int, UserDevice|CustomerDevice> $devices */
                $chunk = $this->fcm->sendToTokens(
                    $devices->map(static fn (UserDevice|CustomerDevice $device): string => $device->token)->values()->all(),
                    $message,
                );
                $result = $result->merge($chunk);

                // Retire dead tokens as we learn about them.
                if ($chunk->deadAddresses !== []) {
                    $this->fcm->retireDeadTokens($chunk->deadAddresses);
                }

                $delivery?->forceFill(['resume_after_id' => $devices->max('id')])->save();

                $onProgress($result);
            });

        $delivery?->forceFill(['resume_after_id' => null])->save();

        return $result;
    }

    private function chunkSize(): int
    {
        return max(1, (int) config('push.chunk_size', 100));
    }
}

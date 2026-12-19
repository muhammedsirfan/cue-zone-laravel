<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Enums\CampaignChannelEnum;
use App\Models\CampaignChannelDelivery;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Notifications\CampaignInApp;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\Notifications\DeliveryResult;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * The in-app notification list.
 *
 * Always deliverable — the destination is a row in this application's own
 * database, so there is nothing to configure and no provider to be down. That
 * makes it the channel worth selecting when a message must be recoverable:
 * push and email are both gone the moment the user misses them.
 *
 * Each chunk's rows and the resume cursor commit together, so a retry after a
 * failure continues after the last committed chunk and never writes a second
 * copy of an entry.
 */
final readonly class DatabaseCampaignChannel implements CampaignChannel
{
    public function channel(): CampaignChannelEnum
    {
        return CampaignChannelEnum::Database;
    }

    public function configurationError(): ?string
    {
        return null;
    }

    public function reachableCount(NotificationCampaign $campaign): int
    {
        // A topic is a Firebase concept with no in-app equivalent.
        if ($campaign->audience->isTopic()) {
            return 0;
        }

        return $this->audience($campaign)->count();
    }

    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult
    {
        if ($campaign->audience->isTopic()) {
            return DeliveryResult::skipped();
        }

        $notification = new CampaignInApp($campaign);

        $delivery = CampaignChannelDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('channel', $this->channel()->value)
            ->first();

        $result = new DeliveryResult(
            sent: (int) $delivery?->sent_count,
            failed: (int) $delivery?->failed_count,
        );

        $this->audience($campaign)
            ->when(
                $delivery?->resume_after_id !== null,
                fn (Builder $query) => $query->where('id', '>', $delivery->resume_after_id),
            )
            ->lazyById(1000)
            ->chunk($this->chunkSize())
            ->each(function (LazyCollection $chunk) use ($notification, $onProgress, $delivery, &$result): void {
                $recipients = $chunk->values()->all();

                try {
                    // Rows and cursor commit together: a failure rolls the chunk back, and a
                    // retry never sees a cursor past rows that were not written.
                    DB::transaction(function () use ($recipients, $notification, $delivery, $chunk): void {
                        Notification::sendNow($recipients, $notification);

                        $delivery?->forceFill(['resume_after_id' => $chunk->max('id')])->save();
                    });

                    $result = $result->merge(new DeliveryResult(sent: count($recipients)));
                } catch (Throwable $e) {
                    // One bad chunk must not abandon the rest of the audience.
                    report($e);

                    $result = $result->merge(new DeliveryResult(failed: count($recipients)));
                }

                $onProgress($result);
            });

        return $result;
    }

    /**
     * @return Builder<User>|Builder<Customer>
     */
    private function audience(NotificationCampaign $campaign): Builder
    {
        if ($campaign->audience->isCustomer()) {
            return CustomerCampaignAudience::fromCampaign($campaign)->query($this->channel(), $campaign->category);
        }

        return CampaignAudience::fromCampaign($campaign)->query($this->channel(), $campaign->category);
    }

    private function chunkSize(): int
    {
        return max(1, (int) config('push.chunk_size', 100));
    }
}

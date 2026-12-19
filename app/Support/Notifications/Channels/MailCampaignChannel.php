<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Enums\CampaignChannelEnum;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Notifications\CampaignMail;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\CampaignDeliveryLedger;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\Contracts\SettlesDeliveryLater;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\Notifications\DeliveryResult;
use Closure;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * Email. Each recipient gets a queued notification job, so a chunk is only
 * pending when this returns: {@see \App\Listeners\RecordCampaignMailDelivery}
 * and {@see CampaignMail::failed()} settle each recipient as sent or failed.
 */
final readonly class MailCampaignChannel implements CampaignChannel, SettlesDeliveryLater
{
    public function channel(): CampaignChannelEnum
    {
        return CampaignChannelEnum::Mail;
    }

    public function configurationError(): ?string
    {
        return config('mail.from.address')
            ? null
            : 'Email is not configured. Set MAIL_FROM_ADDRESS and a mail transport.';
    }

    public function reachableCount(NotificationCampaign $campaign): int
    {
        // A topic is a Firebase concept; there is no email equivalent to count.
        if ($campaign->audience->isTopic()) {
            return 0;
        }

        // Counted in SQL: the audience is a lazy stream, so count() on it would
        // pull every user into memory just to size the preview.
        if ($campaign->audience->isCustomer()) {
            return CustomerCampaignAudience::fromCampaign($campaign)->count($this->channel(), $campaign->category);
        }

        return CampaignAudience::fromCampaign($campaign)
            ->userCount($this->channel(), $campaign->category);
    }

    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult
    {
        if ($campaign->audience->isTopic()) {
            return DeliveryResult::skipped();
        }

        $notification = new CampaignMail($campaign);
        $result = new DeliveryResult;

        $this->audience($campaign)
            ->chunk($this->chunkSize())
            ->each(function (LazyCollection $users) use ($campaign, $notification, $onProgress, &$result): void {
                // Counted before dispatch: a sync or fast worker may settle a
                // recipient before send() returns.
                CampaignDeliveryLedger::queued($campaign, $this->channel(), $users->count());

                // One recipient at a time, so a dispatch that throws part-way
                // settles only the recipient it failed on.
                foreach ($users as $user) {
                    try {
                        Notification::send($user, $notification);
                    } catch (Throwable $e) {
                        // One bad recipient must not abandon the rest of the audience.
                        report($e);

                        // The sync queue has already run CampaignMail::failed().
                        if (! $this->dispatchesSynchronously()) {
                            CampaignDeliveryLedger::failedToQueue($campaign, $this->channel(), 1);
                        }

                        $result = $result->merge(new DeliveryResult(failed: 1));
                    }
                }

                $onProgress($result);
            });

        return $result;
    }

    private function dispatchesSynchronously(): bool
    {
        return config('queue.connections.'.config('queue.default').'.driver') === 'sync';
    }

    /**
     * @return LazyCollection<int, User>|LazyCollection<int, Customer>
     */
    private function audience(NotificationCampaign $campaign): LazyCollection
    {
        if ($campaign->audience->isCustomer()) {
            return CustomerCampaignAudience::fromCampaign($campaign)->customers($this->channel(), $campaign->category);
        }

        return CampaignAudience::fromCampaign($campaign)
            ->users($this->channel(), $campaign->category);
    }

    private function chunkSize(): int
    {
        return max(1, (int) config('push.chunk_size', 100));
    }
}

<?php

declare(strict_types=1);

namespace App\Support\Notifications\Channels;

use App\Enums\CampaignChannelEnum;
use App\Models\CampaignChannelDelivery;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use App\Support\Notifications\CampaignSmsEstimator;
use App\Support\Notifications\ChannelStoppedSending;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\Contracts\ChecksBeforeSending;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\Notifications\DeliveryResult;
use App\Support\Sms\SmsGate;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Marketing and service text messages to customers, through {@see SmsGate}.
 *
 * One message at a time, and the resume point is saved BEFORE each message goes
 * out, because a text costs money and a retry must not text anyone twice: a
 * crash between the save and the provider call loses at most that one message,
 * never repeats it. The cursor is deliberately not cleared at the end.
 */
final readonly class SmsCampaignChannel implements CampaignChannel, ChecksBeforeSending
{
    private const int PROGRESS_EVERY = 50;

    public function __construct(
        private CampaignSmsEstimator $estimator,
        private SmsGate $gate,
    ) {}

    public function channel(): CampaignChannelEnum
    {
        return CampaignChannelEnum::Sms;
    }

    public function configurationError(): ?string
    {
        return null;
    }

    /**
     * Checked when the campaign goes out: a scheduled campaign may meet a cap
     * used up since it was composed. A resumed send is not re-checked, since its
     * own messages already count toward the cap.
     */
    public function refusalFor(NotificationCampaign $campaign): ?string
    {
        if (! $campaign->audience->isCustomer() || $this->delivery($campaign)?->resume_after_id !== null) {
            return null;
        }

        return $this->estimator->estimate($campaign)->refusal === null
            ? null
            : __('api.sms_daily_cap_exceeded');
    }

    public function reachableCount(NotificationCampaign $campaign): int
    {
        return $campaign->audience->isCustomer() ? $this->audience($campaign)->count() : 0;
    }

    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult
    {
        if (! $campaign->audience->isCustomer()) {
            return DeliveryResult::skipped();
        }

        $delivery = $this->delivery($campaign);
        $resumeAfter = $delivery?->resume_after_id;
        $result = new DeliveryResult(sent: (int) $delivery?->sent_count, failed: (int) $delivery?->failed_count);
        $sinceProgress = 0;

        $this->audience($campaign)
            ->when($resumeAfter !== null, static fn (Builder $query) => $query->where('id', '>', (int) $resumeAfter))
            ->lazyById(max(1, (int) config('sms.campaign_chunk_size', 200)))
            ->each(function (Customer $customer) use ($campaign, $delivery, $onProgress, &$result, &$sinceProgress): void {
                // Consent is read again for each recipient: the stream above may
                // have fetched this customer before they opted out.
                $number = $customer->routeNotificationForSms();

                if ($number === null || ! $customer->acceptsNotificationOn($this->channel(), $campaign->category)) {
                    return;
                }

                $previous = $delivery?->resume_after_id;
                $delivery?->forceFill(['resume_after_id' => $customer->id])->save();

                try {
                    $outcome = $this->gate->sendCampaign($number, $this->estimator->textFor($campaign, $customer->preferredLocale()));
                } catch (Throwable $e) {
                    // One bad recipient must not abandon the rest of the audience.
                    report($e);
                    $outcome = ['status' => 'failed', 'error' => $e->getMessage(), 'segments' => 0];
                }

                // Stop rather than walk the rest of the audience as failures. This
                // customer was not texted, so the cursor goes back to before them.
                if ($outcome['error'] === SmsGate::DAILY_CAP) {
                    $delivery?->forceFill(['resume_after_id' => $previous])->save();
                    $onProgress($result);

                    throw new ChannelStoppedSending(__('api.sms_daily_cap_reached'));
                }

                $result = $result->merge($outcome['status'] === 'sent' ? new DeliveryResult(sent: 1) : new DeliveryResult(failed: 1));
                $delivery?->forceFill(['sent_count' => $result->sent, 'failed_count' => $result->failed])->save();

                if (++$sinceProgress === self::PROGRESS_EVERY) {
                    $sinceProgress = 0;
                    $onProgress($result);
                }
            });

        $onProgress($result);

        return $result;
    }

    /**
     * @return Builder<Customer>
     */
    private function audience(NotificationCampaign $campaign): Builder
    {
        return CustomerCampaignAudience::fromCampaign($campaign)->query($this->channel(), $campaign->category);
    }

    private function delivery(NotificationCampaign $campaign): ?CampaignChannelDelivery
    {
        return CampaignChannelDelivery::query()
            ->where('campaign_id', $campaign->id)
            ->where('channel', $this->channel()->value)
            ->first();
    }
}

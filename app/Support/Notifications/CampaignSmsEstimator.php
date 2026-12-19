<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Support\DisplayTime;
use App\Support\Sms\SmsSegments;
use App\Support\Sms\SmsUsage;
use Carbon\CarbonInterface;

/**
 * The send dialog's SMS numbers, and the text the channel sends. Also the
 * server's check that a campaign fits the cap of the day it goes out.
 */
final class CampaignSmsEstimator
{
    public function estimate(NotificationCampaign $campaign): CampaignSmsEstimate
    {
        $recipients = CustomerCampaignAudience::fromCampaign($campaign)->count(CampaignChannelEnum::Sms, $campaign->category);
        $count = SmsSegments::count($this->textFor($campaign, (string) config('app.default_locale')));
        $total = $recipients * $count['segments'];

        $sendDay = $this->sendDay($campaign);
        $cap = (int) config('sms.campaign_daily_cap');
        $remaining = $cap > 0 ? max(0, $cap - SmsUsage::segmentsSentOn($sendDay)) : null;

        return new CampaignSmsEstimate(
            recipients: $recipients,
            encoding: $count['encoding'],
            segments: $count['segments'],
            totalSegments: $total,
            sendDay: $sendDay,
            dailyRemaining: $remaining,
            refusal: $remaining !== null && $total > $remaining ? CampaignSmsEstimate::DAILY_CAP : null,
        );
    }

    /**
     * The message for one recipient: the campaign's SMS text, plus the opt-out
     * line on marketing in the recipient's language.
     */
    public function textFor(NotificationCampaign $campaign, ?string $locale = null): string
    {
        $text = (string) $campaign->valueFor(CampaignChannelEnum::Sms, 'body');

        if ($campaign->category !== NotificationCategoryEnum::Marketing || ! config('campaigns.sms.opt_out_line')) {
            return $text;
        }

        return $text."\n".__('api.sms_opt_out', [], $locale);
    }

    /** The business day it goes out: the scheduled day for a future schedule, otherwise today. */
    private function sendDay(NotificationCampaign $campaign): string
    {
        $scheduledAt = $campaign->scheduled_at;

        return DisplayTime::local($scheduledAt instanceof CarbonInterface && $scheduledAt->isFuture() ? $scheduledAt : now())->toDateString();
    }
}

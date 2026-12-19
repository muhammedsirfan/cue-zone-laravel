<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\Notification;

/** Makes the push channel throw, as an FCM outage would. */
function failingMessaging(): void
{
    config(['push.enabled' => true]);

    app()->bind(Kreait\Firebase\Contract\Messaging::class, function (): never {
        throw new RuntimeException('The service is currently unavailable.');
    });
}

it('asks the queue to retry a channel that threw', function (): void {
    Notification::fake();
    failingMessaging();

    UserDevice::factory()->create();
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm])
        ->create();

    // Throwing is what hands the job back to the queue; swallowing it would
    // make `$tries` dead and turn an outage into a permanent failure.
    expect(fn () => SendNotificationCampaignJob::dispatchSync($campaign))
        ->toThrow(RuntimeException::class);

    // The failure is recorded per channel, ready for the next attempt to pick
    // up only what did not land. (A real queue would release the job here; the
    // sync queue calls `failed()` straight away, so campaign state is not
    // asserted on.)
    expect($campaign->fresh()->deliveries()->sole()->state)
        ->toBe(CampaignStateEnum::Failed);
});

it('settles as failed once the attempts are spent', function (): void {
    Notification::fake();
    failingMessaging();

    UserDevice::factory()->create();
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm])
        ->create();

    $job = new SendNotificationCampaignJob($campaign);
    $job->tries = 1;

    dispatch_sync($job);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed);
});

it('does not retry a channel that is simply not configured', function (): void {
    Notification::fake();
    // Push is off. Another attempt would produce exactly the same result.
    config(['push.enabled' => false]);

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm])
        ->create();

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed)
        ->and($campaign->fresh()->failure_reason)->toContain('PUSH_ENABLED');
});

it('keeps a channel that already landed out of the retry', function (): void {
    Notification::fake();
    fakeMessaging();

    User::factory()->create();
    UserDevice::factory()->create();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm, CampaignChannelEnum::Database])
        ->create();

    SendNotificationCampaignJob::dispatchSync($campaign);

    // Mark push failed, as an outage mid-send would have, then run again.
    CampaignChannelDelivery::query()
        ->where('campaign_id', $campaign->id)
        ->where('channel', CampaignChannelEnum::Fcm->value)
        ->update(['state' => CampaignStateEnum::Failed->value]);

    $before = $campaign->deliveries()
        ->where('channel', CampaignChannelEnum::Database->value)
        ->sole()->sent_count;

    SendNotificationCampaignJob::dispatchSync($campaign->fresh());

    // The in-app channel was already sent, so it must not write a second round
    // of notifications to everyone.
    expect($campaign->fresh()->deliveries()
        ->where('channel', CampaignChannelEnum::Database->value)
        ->sole()->sent_count)->toBe($before);
});

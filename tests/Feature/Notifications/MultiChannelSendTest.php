<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotificationPreference;
use App\Notifications\CampaignMail;
use Illuminate\Support\Facades\Notification;

function bothChannels(array $attributes = []): NotificationCampaign
{
    return NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm, CampaignChannelEnum::Mail])
        ->create($attributes);
}

function deliveryFor(NotificationCampaign $campaign, CampaignChannelEnum $channel): CampaignChannelDelivery
{
    return $campaign->deliveries()->where('channel', $channel->value)->sole();
}

it('records one delivery row per selected channel', function (): void {
    Notification::fake();
    fakeMessaging();

    $recipient = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $recipient->id]);

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    // Mail reaches every user in the audience, which includes the campaign's
    // own creator; push only reaches the one user who registered a device. The
    // faked notifications never leave, so the mail recipients stay pending.
    expect($campaign->deliveries()->count())->toBe(2)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Fcm)->sent_count)->toBe(1)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Mail)->sent_count)->toBe(0)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Mail)->pending_count)->toBe(User::query()->count());

    Notification::assertSentTo($recipient, CampaignMail::class);
});

it('rolls the per-channel counters up onto the campaign', function (): void {
    fakeMessaging();

    $recipient = User::factory()->create();
    UserDevice::factory()->count(2)->create(['user_id' => $recipient->id]);

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    // 2 devices on push + every addressable user on mail.
    expect($campaign->fresh()->sent_count)->toBe(2 + User::query()->count())
        ->and($campaign->fresh()->state)->toBe(CampaignStateEnum::Sent);
});

it('marks the campaign failed when any one channel fails', function (): void {
    Notification::fake();
    // Push is off, so only the mail channel can deliver.
    config(['push.enabled' => false]);

    User::factory()->create();

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    // Reporting "sent" when half the audience got nothing is the worse lie.
    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Fcm)->state)->toBe(CampaignStateEnum::Failed)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Mail)->state)->toBe(CampaignStateEnum::Sent);
});

it('records why an unconfigured channel could not send', function (): void {
    Notification::fake();
    config(['push.enabled' => false]);

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    // The operator is told what to fix, not just that something is wrong.
    expect(deliveryFor($campaign, CampaignChannelEnum::Fcm)->failure_reason)
        ->toContain('PUSH_ENABLED');
});

it('does not resend a channel that already succeeded when the job is retried', function (): void {
    Notification::fake();
    fakeMessaging();

    $recipient = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $recipient->id]);

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);
    SendNotificationCampaignJob::dispatchSync($campaign->fresh());

    // A retry after one channel fails must not re-mail everyone who already
    // received it.
    Notification::assertSentToTimes($recipient, CampaignMail::class, 1);
    expect($campaign->deliveries()->count())->toBe(2)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Mail)->pending_count)->toBe(User::query()->count());
});

it('excludes a user who opted out of that channel and category', function (): void {
    Notification::fake();
    fakeMessaging();

    $optedOut = User::factory()->create();
    $subscribed = User::factory()->create();

    UserNotificationPreference::query()->create([
        'user_id' => $optedOut->id,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out_at' => now(),
    ]);

    $campaign = bothChannels(['category' => NotificationCategoryEnum::Marketing]);
    SendNotificationCampaignJob::dispatchSync($campaign);

    Notification::assertNotSentTo($optedOut, CampaignMail::class);
    Notification::assertSentTo($subscribed, CampaignMail::class);
});

it('still reaches an opted-out user for a security campaign', function (): void {
    Notification::fake();
    fakeMessaging();

    $optedOut = User::factory()->create();

    UserNotificationPreference::query()->create([
        'user_id' => $optedOut->id,
        'channel' => CampaignChannelEnum::Mail->value,
        'category' => NotificationCategoryEnum::Security->value,
        'opted_out_at' => now(),
    ]);

    $campaign = bothChannels(['category' => NotificationCategoryEnum::Security]);
    SendNotificationCampaignJob::dispatchSync($campaign);

    // Security is non-optoutable, so a stored opt-out row must be ignored.
    Notification::assertSentTo($optedOut, CampaignMail::class);
});

it('does not send an opted-out user push either', function (): void {
    Notification::fake();
    fakeMessaging();

    $optedOut = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $optedOut->id]);

    UserNotificationPreference::query()->create([
        'user_id' => $optedOut->id,
        'channel' => CampaignChannelEnum::Fcm->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out_at' => now(),
    ]);

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm])
        ->create(['category' => NotificationCategoryEnum::Marketing]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect(deliveryFor($campaign, CampaignChannelEnum::Fcm)->reachable_count)->toBe(0)
        ->and(deliveryFor($campaign, CampaignChannelEnum::Fcm)->sent_count)->toBe(0);
});

it('fails a campaign with no channels rather than silently doing nothing', function (): void {
    Notification::fake();
    fakeMessaging();

    $campaign = NotificationCampaign::factory()->create(['channels' => []]);
    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed)
        ->and($campaign->fresh()->failure_reason)->toContain('no delivery channels');
});

it('counts an email as sent only once the transport accepts it', function (): void {
    fakeMessaging();

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    $mail = deliveryFor($campaign, CampaignChannelEnum::Mail);

    expect($mail->sent_count)->toBe(User::query()->count())
        ->and($mail->pending_count)->toBe(0)
        ->and($mail->failed_count)->toBe(0);
});

it('counts a queued email that finally fails as failed, not sent', function (): void {
    Notification::fake();
    fakeMessaging();

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    $pending = deliveryFor($campaign, CampaignChannelEnum::Mail)->pending_count;

    new CampaignMail($campaign)->failed(new RuntimeException('SMTP down'));

    $mail = deliveryFor($campaign, CampaignChannelEnum::Mail);

    expect($mail->pending_count)->toBe($pending - 1)
        ->and($mail->failed_count)->toBe(1)
        ->and($campaign->fresh()->failed_count)->toBe(1);
});

it('settles only the recipient whose dispatch threw', function (): void {
    fakeMessaging();
    $failing = User::factory()->create();

    Illuminate\Support\Facades\Event::listen(Illuminate\Notifications\Events\NotificationSending::class, function ($event) use ($failing): void {
        if ($event->notifiable->is($failing)) {
            throw new RuntimeException('SMTP down');
        }
    });

    $campaign = bothChannels();
    SendNotificationCampaignJob::dispatchSync($campaign);

    $mail = deliveryFor($campaign, CampaignChannelEnum::Mail);

    expect($mail->failed_count)->toBe(1)
        ->and($mail->sent_count)->toBe(User::query()->count() - 1)
        ->and($mail->pending_count)->toBe(0);
});

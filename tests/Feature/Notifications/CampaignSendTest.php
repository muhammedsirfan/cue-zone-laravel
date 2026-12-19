<?php

declare(strict_types=1);

use App\Enums\CampaignStateEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\CampaignCompleted;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

it('sends to every pushable device and records the counts', function (): void {
    fakeMessaging();

    $operator = User::factory()->superAdmin()->create();
    $recipients = User::factory()->count(2)->create();

    foreach ($recipients as $recipient) {
        UserDevice::factory()->count(2)->create(['user_id' => $recipient->id]);
    }

    $campaign = NotificationCampaign::factory()->create(['created_by' => $operator->id]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    $campaign->refresh();

    expect($campaign->state)->toBe(CampaignStateEnum::Sent)
        ->and(fcmDelivery($campaign)->reachable_count)->toBe(4)
        // Every user matching the audience, not just those with a device: the
        // count is channel-agnostic now, and the operator is reachable by email.
        ->and($campaign->recipients_count)->toBe(3)
        ->and($campaign->sent_count)->toBe(4)
        ->and($campaign->failed_count)->toBe(0)
        ->and($campaign->sent_at)->not->toBeNull();
});

it('retires tokens firebase reports as permanently dead', function (): void {
    $dead = UserDevice::factory()->create();
    $alive = UserDevice::factory()->create();

    fakeMessaging(fn (string $token): Kreait\Firebase\Messaging\SendReport => $token === $dead->token
        ? tokenDead($token)
        : tokenDelivered($token));

    SendNotificationCampaignJob::dispatchSync(NotificationCampaign::factory()->create());

    expect($dead->fresh()->failed_at)->not->toBeNull()
        ->and($alive->fresh()->failed_at)->toBeNull()
        ->and(UserDevice::query()->pushable()->count())->toBe(1);
});

it('never retires a device on a transient firebase failure', function (): void {
    $devices = UserDevice::factory()->count(3)->create();

    fakeMessaging(fn (string $token): Kreait\Firebase\Messaging\SendReport => tokenTransient($token));

    $campaign = NotificationCampaign::factory()->create();
    SendNotificationCampaignJob::dispatchSync($campaign);

    expect(UserDevice::query()->whereNotNull('failed_at')->count())->toBe(0)
        ->and(UserDevice::query()->pushable()->count())->toBe(3)
        ->and($campaign->fresh()->failed_count)->toBe(3)
        ->and($campaign->fresh()->sent_count)->toBe(0);
});

it('skips devices that are muted, inactive or already dead', function (): void {
    fakeMessaging();

    $user = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $user->id]);
    UserDevice::factory()->muted()->create(['user_id' => $user->id]);
    UserDevice::factory()->inactive()->create(['user_id' => $user->id]);
    UserDevice::factory()->failed()->create(['user_id' => $user->id]);

    $campaign = NotificationCampaign::factory()->create();
    SendNotificationCampaignJob::dispatchSync($campaign);

    expect(fcmDelivery($campaign)->reachable_count)->toBe(1)
        ->and($campaign->fresh()->sent_count)->toBe(1);
});

it('marks the campaign failed when push is disabled', function (): void {
    config(['push.enabled' => false]);

    $campaign = NotificationCampaign::factory()->create();
    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Failed)
        ->and(fcmDelivery($campaign)->failure_reason)->toContain('PUSH_ENABLED');
});

it('notifies the operator when a campaign finishes', function (): void {
    Notification::fake();
    fakeMessaging();

    $operator = User::factory()->superAdmin()->create();
    UserDevice::factory()->create();

    SendNotificationCampaignJob::dispatchSync(
        NotificationCampaign::factory()->create(['created_by' => $operator->id]),
    );

    Notification::assertSentTo($operator, CampaignCompleted::class);
});

it('hands a topic campaign to firebase without counting recipients', function (): void {
    fakeMessaging();

    UserDevice::factory()->count(3)->create();

    $campaign = NotificationCampaign::factory()->topic('announcements')->create();
    SendNotificationCampaignJob::dispatchSync($campaign);

    $campaign->refresh();

    // Firebase fans topics out itself, so there is no per-device report to count.
    expect($campaign->state)->toBe(CampaignStateEnum::Sent)
        ->and(fcmDelivery($campaign)->reachable_count)->toBe(0)
        ->and($campaign->sent_count)->toBe(0);
});

it('delivers even when the broadcaster is unreachable', function (): void {
    Notification::fake();
    fakeMessaging();
    Log::spy();

    // Reverb being down took the whole campaign with it: the progress event is
    // broadcast before the first push, and its exception aborted the send.
    $this->mock(BroadcastFactory::class)
        ->shouldReceive('queue')
        ->andThrow(new RuntimeException('Pusher error: cURL error 7: Failed to connect'));

    $operator = User::factory()->superAdmin()->create();
    UserDevice::factory()->create();

    $campaign = NotificationCampaign::factory()->create(['created_by' => $operator->id]);
    SendNotificationCampaignJob::dispatchSync($campaign);

    $campaign->refresh();

    expect($campaign->state)->toBe(CampaignStateEnum::Sent)
        ->and($campaign->sent_count)->toBe(1)
        ->and($campaign->failure_reason)->toBeNull();
});

it('logs why campaign progress could not be broadcast', function (): void {
    Notification::fake();
    fakeMessaging();
    Log::spy();

    $this->mock(BroadcastFactory::class)
        ->shouldReceive('queue')
        ->andThrow(new RuntimeException('Pusher error: cURL error 7: Failed to connect'));

    SendNotificationCampaignJob::dispatchSync(NotificationCampaign::factory()->create());

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Could not broadcast campaign progress.'
            && str_contains($context['reason'], 'cURL error 7'));
});

it('keeps a delivered campaign marked sent when the operator cannot be notified', function (): void {
    fakeMessaging();
    Log::spy();

    // announce() runs after the campaign is marked sent, so an unreachable
    // channel used to reach the handler's catch and rewrite it as failed.
    $this->mock(NotificationDispatcher::class)
        ->shouldReceive('send')
        ->andThrow(new RuntimeException('Mail transport unavailable'));

    $operator = User::factory()->superAdmin()->create();
    UserDevice::factory()->create();

    $campaign = NotificationCampaign::factory()->create(['created_by' => $operator->id]);
    SendNotificationCampaignJob::dispatchSync($campaign);

    $campaign->refresh();

    expect($campaign->state)->toBe(CampaignStateEnum::Sent)
        ->and($campaign->sent_count)->toBe(1)
        ->and($campaign->failure_reason)->toBeNull();
});

it('logs why the campaign operator could not be notified', function (): void {
    fakeMessaging();
    Log::spy();

    $this->mock(NotificationDispatcher::class)
        ->shouldReceive('send')
        ->andThrow(new RuntimeException('Mail transport unavailable'));

    $operator = User::factory()->superAdmin()->create();
    UserDevice::factory()->create();

    SendNotificationCampaignJob::dispatchSync(
        NotificationCampaign::factory()->create(['created_by' => $operator->id]),
    );

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Could not notify the campaign operator.'
            && str_contains($context['reason'], 'Mail transport unavailable'));
});

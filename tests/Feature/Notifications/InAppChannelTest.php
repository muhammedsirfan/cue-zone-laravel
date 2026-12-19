<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserNotificationPreference;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;

it('writes a notification row for every recipient', function (): void {
    fakeMessaging();
    $recipient = User::factory()->create();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Database])
        ->create();

    SendNotificationCampaignJob::dispatchSync($campaign);

    // The only channel a user can come back to: push and email are gone the
    // moment they are missed.
    expect($recipient->notifications()->count())->toBe(1)
        ->and($recipient->notifications()->sole()->data['title'])->toBe($campaign->title);
});

it('is always deliverable, needing no configuration', function (): void {
    fakeMessaging();
    // Neither push nor mail is usable here.
    config(['push.enabled' => false, 'mail.from.address' => null]);
    User::factory()->create();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Database])
        ->create();

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($campaign->fresh()->state)->toBe(CampaignStateEnum::Sent);
});

it('respects an opt-out like any other channel', function (): void {
    fakeMessaging();
    $optedOut = User::factory()->create();

    UserNotificationPreference::query()->create([
        'user_id' => $optedOut->id,
        'channel' => CampaignChannelEnum::Database->value,
        'category' => NotificationCategoryEnum::Marketing->value,
        'opted_out_at' => now(),
    ]);

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Database])
        ->create(['category' => NotificationCategoryEnum::Marketing]);

    SendNotificationCampaignJob::dispatchSync($campaign);

    expect($optedOut->notifications()->count())->toBe(0);
});

it('lists a user their own notifications with an unread count', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    SendNotificationCampaignJob::dispatchSync(
        NotificationCampaign::factory()->channels([CampaignChannelEnum::Database])->create(),
    );

    actingAs($user);

    getJson(route('inbox.index'))
        ->assertOk()
        ->assertJsonPath('unread', 1)
        ->assertJsonCount(1, 'notifications');
});

it('keeps one user\'s inbox out of another\'s', function (): void {
    fakeMessaging();
    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    SendNotificationCampaignJob::dispatchSync(
        NotificationCampaign::factory()->channels([CampaignChannelEnum::Database])->create(),
    );

    $notification = $owner->notifications()->sole();

    actingAs($stranger);

    // Someone else's id must 404, not mark their notification read.
    patchJson(route('inbox.read', ['notification' => $notification->id]))
        ->assertNotFound();

    expect($notification->fresh()->read_at)->toBeNull();
});

it('marks one notification read', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    SendNotificationCampaignJob::dispatchSync(
        NotificationCampaign::factory()->channels([CampaignChannelEnum::Database])->create(),
    );

    actingAs($user);
    $notification = $user->notifications()->sole();

    patchJson(route('inbox.read', ['notification' => $notification->id]))->assertOk();

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('marks every notification read at once', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    foreach (range(1, 3) as $ignored) {
        SendNotificationCampaignJob::dispatchSync(
            NotificationCampaign::factory()->channels([CampaignChannelEnum::Database])->create(),
        );
    }

    actingAs($user);

    patchJson(route('inbox.read-all'))->assertRedirect();

    expect($user->unreadNotifications()->count())->toBe(0);
});

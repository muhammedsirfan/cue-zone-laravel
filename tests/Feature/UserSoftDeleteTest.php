<?php

declare(strict_types=1);

use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Fcm\DeviceAudience;

it('soft deletes a user rather than removing the row', function (): void {
    $user = User::factory()->create();

    $user->delete();

    expect(User::query()->find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id))->not->toBeNull()
        ->and($user->fresh()?->deleted_at ?? User::withTrashed()->find($user->id)->deleted_at)->not->toBeNull();
});

it('deletes a user who created a notification campaign', function (): void {
    // `notification_campaigns.created_by` is a RESTRICT foreign key. While users
    // were hard-deleted this threw an integrity-constraint violation, so the
    // admin UI 500'd on any user who had ever composed a campaign.
    $creator = User::factory()->create();

    NotificationCampaign::factory()->create(['created_by' => $creator->id]);

    $creator->delete();

    expect(User::query()->find($creator->id))->toBeNull()
        // The campaign survives and stays attributable to its author.
        ->and(NotificationCampaign::query()->count())->toBe(1);
});

it('does not authenticate a soft deleted user', function (): void {
    $user = User::factory()->create(['password' => 'password-under-test']);

    $user->delete();

    expect(auth()->attempt(['email' => $user->email, 'password' => 'password-under-test']))->toBeFalse();
});

it('excludes devices belonging to a soft deleted user from the push audience', function (): void {
    // user_devices cascades on user delete, but a soft delete is an UPDATE, so
    // the cascade never fires and the rows stay behind. The audience must still
    // leave them out, or a deleted account keeps receiving pushes.
    $user = User::factory()->create();

    UserDevice::factory()->for($user)->create([
        'status' => 1,
        'push_enabled' => true,
        'failed_at' => null,
    ]);

    $audience = DeviceAudience::fromArray([]);

    expect($audience->deviceCount())->toBe(1);

    $user->delete();

    expect($audience->deviceCount())->toBe(0);
});

it('unsubscribes a deleted users devices from their FCM topics', function (): void {
    fakeMessaging();

    $user = User::factory()->create();
    $device = UserDevice::factory()->for($user)->create([
        'status' => 1,
        'push_enabled' => true,
        'topics' => ['marketing', 'account'],
    ]);

    $user->delete();

    // Topic campaigns are fanned out by Firebase against ITS subscription list,
    // so excluding the row from DeviceAudience does nothing for them. Until this
    // ran, a deleted account kept receiving every topic campaign for as long as
    // the tier-1 retention window (90 days by default).
    expect(collect(messagingSpy()->topicUnsubscriptions)->pluck('topic')->all())
        ->toEqualCanonicalizing(['marketing', 'account'])
        ->and(collect(messagingSpy()->topicUnsubscriptions)->pluck('tokens')->flatten()->unique()->all())
        ->toBe([$device->token]);
});

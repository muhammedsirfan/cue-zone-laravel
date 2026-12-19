<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserDevice;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders the campaign list page', function (): void {
    actingAsAdmin();

    get(route('admin.notifications.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/notifications/index'));
});

it('renders the compose page with its dropdown options', function (): void {
    actingAsAdmin();
    UserDevice::factory()->create(['app_version' => '3.1.0']);

    get(route('admin.notifications.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/notifications/add')
            ->has('options.audiences', 7)
            ->has('options.platforms', 3)
            ->where('options.appVersions', ['3.1.0'])
            ->has('options.roles'));
});

it('renders a campaign detail page', function (): void {
    actingAsAdmin();
    $campaign = App\Models\NotificationCampaign::factory()->sent()->create();

    get(route('admin.notifications.show', $campaign->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/notifications/show')
            ->where('campaign.uuid', $campaign->uuid));
});

it('renders the admin devices page', function (): void {
    actingAsAdmin();

    get(route('admin.devices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/devices/index'));
});

it('renders the user notification settings page', function (): void {
    actingAs(User::factory()->create());

    get(route('notifications.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/notifications')
            ->has('firebaseConfigured'));
});

it('lets a user mute their own device', function (): void {
    $user = User::factory()->create();
    $device = UserDevice::factory()->create(['user_id' => $user->id]);

    actingAs($user)
        ->patch(route('notifications.devices.update', $device->uuid), [
            'push_enabled' => false,
        ])->assertRedirect();

    expect($device->fresh()->push_enabled)->toBeFalse();
});

it('stops a user touching someone else’s device', function (): void {
    $device = UserDevice::factory()->create();

    actingAs(User::factory()->create())
        ->delete(route('notifications.devices.destroy', $device->uuid))
        ->assertForbidden();

    expect(UserDevice::query()->find($device->id))->not->toBeNull();
});

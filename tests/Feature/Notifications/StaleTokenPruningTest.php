<?php

declare(strict_types=1);

use App\Enums\DevicePlatformEnum;
use App\Models\User;
use App\Models\UserDevice;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

it('deletes a device whose token has not been refreshed past the cutoff', function (): void {
    config(['push.stale_token_days' => 60]);

    $stale = UserDevice::factory()->staleToken(90)->create();
    $fresh = UserDevice::factory()->create();

    artisan('push:prune-devices')->assertSuccessful();

    expect(UserDevice::query()->find($stale->id))->toBeNull()
        ->and(UserDevice::query()->find($fresh->id))->not->toBeNull();
});

it('keeps a token refreshed just inside the cutoff', function (): void {
    config(['push.stale_token_days' => 60]);

    $device = UserDevice::factory()->staleToken(59)->create();

    artisan('push:prune-devices')->assertSuccessful();

    expect(UserDevice::query()->find($device->id))->not->toBeNull();
});

it('prunes on token freshness, not on liveness', function (): void {
    config(['push.stale_token_days' => 60]);

    $device = UserDevice::factory()->staleToken(90)->create();

    // A heartbeat today — the device is plainly alive, but its token is stale.
    actingAs($device->user)
        ->patchJson(route('devices.heartbeat'), ['device_id' => $device->device_id])
        ->assertOk();

    expect($device->fresh()->last_used_at->isToday())->toBeTrue();

    artisan('push:prune-devices')->assertSuccessful();

    expect(UserDevice::query()->find($device->id))->toBeNull();
});

it('does not let a heartbeat pass as a token refresh', function (): void {
    $device = UserDevice::factory()->staleToken(90)->create();
    $before = $device->token_refreshed_at;

    actingAs($device->user)
        ->patchJson(route('devices.heartbeat'), ['device_id' => $device->device_id])
        ->assertOk();

    expect($device->fresh()->token_refreshed_at->timestamp)->toBe($before->timestamp);
});

it('resets the clock when a client re-asserts the same token', function (): void {
    config(['push.stale_token_days' => 60]);

    $user = User::factory()->create();
    $device = UserDevice::factory()->staleToken(90)->create(['user_id' => $user->id]);

    actingAs($user)->postJson(route('devices.register'), [
        'device_id' => $device->device_id,
        'token' => $device->token,
        'platform' => DevicePlatformEnum::Web->value,
    ])->assertOk();

    artisan('push:prune-devices')->assertSuccessful();

    expect(UserDevice::query()->find($device->id))->not->toBeNull()
        ->and($device->fresh()->token_refreshed_at->isToday())->toBeTrue();
});

it('always stamps the refresh timestamp on registration', function (): void {
    // Pruning compares the column directly so the index stays usable. That is
    // only correct because a row can never carry a null here: `register()` is
    // the sole insert path, and a null would read as "never stale" and keep a
    // dead token alive forever.
    $device = UserDevice::register(User::factory()->create(), [
        'token' => 'fresh-token',
        'device_id' => 'device-1',
        'platform' => DevicePlatformEnum::Web->value,
    ]);

    expect($device->token_refreshed_at)->not->toBeNull();
});

it('honours a configured cutoff', function (): void {
    config(['push.stale_token_days' => 7]);

    $device = UserDevice::factory()->staleToken(10)->create();

    artisan('push:prune-devices')->assertSuccessful();

    expect(UserDevice::query()->find($device->id))->toBeNull();
});

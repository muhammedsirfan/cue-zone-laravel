<?php

declare(strict_types=1);

use App\Enums\DevicePlatformEnum;
use App\Models\User;
use App\Models\UserDevice;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

/**
 * @return array<string, string>
 */
function devicePayload(array $overrides = []): array
{
    return [
        'device_id' => 'device-abc',
        'token' => str_repeat('t', 180),
        'platform' => DevicePlatformEnum::Web->value,
        'device_name' => 'Chrome on macOS',
        ...$overrides,
    ];
}

it('registers a device for the authenticated user', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->postJson(route('devices.register'), devicePayload())
        ->assertCreated()
        ->assertJsonStructure(['uuid', 'device_id', 'registered_at']);

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('updates the existing row when the same device refreshes its token', function (): void {
    $user = User::factory()->create();

    actingAs($user)->postJson(route('devices.register'), devicePayload())->assertCreated();

    $original = UserDevice::query()->where('user_id', $user->id)->sole();

    actingAs($user)
        ->postJson(route('devices.register'), devicePayload(['token' => str_repeat('z', 180)]))
        ->assertOk();

    $refreshed = UserDevice::query()->where('user_id', $user->id)->sole();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and($refreshed->id)->toBe($original->id)
        ->and($refreshed->token_hash)->not->toBe($original->token_hash);
});

it('reassigns a token that reappears under a different user', function (): void {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $token = str_repeat('s', 180);

    actingAs($first)->postJson(route('devices.register'), devicePayload(['token' => $token]))->assertCreated();
    actingAs($second)->postJson(route('devices.register'), devicePayload([
        'device_id' => 'device-xyz',
        'token' => $token,
    ]))->assertCreated();

    expect(UserDevice::query()->where('token_hash', UserDevice::hashToken($token))->count())->toBe(1)
        ->and(UserDevice::query()->where('token_hash', UserDevice::hashToken($token))->sole()->user_id)->toBe($second->id);
});

it('revives a device that had been marked failed', function (): void {
    $user = User::factory()->create();
    UserDevice::factory()->failed()->create([
        'user_id' => $user->id,
        'device_id' => 'device-abc',
    ]);

    actingAs($user)->postJson(route('devices.register'), devicePayload())->assertOk();

    expect(UserDevice::query()->where('user_id', $user->id)->sole()->failed_at)->toBeNull();
});

it('records a heartbeat so last_used_at stays current', function (): void {
    $user = User::factory()->create();
    $device = UserDevice::factory()->create([
        'user_id' => $user->id,
        'device_id' => 'device-abc',
        'last_used_at' => now()->subWeek(),
    ]);

    actingAs($user)
        ->patchJson(route('devices.heartbeat'), ['device_id' => 'device-abc'])
        ->assertOk();

    expect($device->fresh()->last_used_at->isToday())->toBeTrue();
});

it('unregisters only the caller’s own device', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    UserDevice::factory()->create(['user_id' => $owner->id, 'device_id' => 'shared-id']);
    UserDevice::factory()->create(['user_id' => $other->id, 'device_id' => 'shared-id']);

    actingAs($owner)
        ->deleteJson(route('devices.unregister'), ['device_id' => 'shared-id'])
        ->assertNoContent();

    expect(UserDevice::query()->where('user_id', $owner->id)->count())->toBe(0)
        ->and(UserDevice::query()->where('user_id', $other->id)->count())->toBe(1);
});

it('rejects an unknown platform', function (): void {
    actingAs(User::factory()->create())
        ->postJson(route('devices.register'), devicePayload(['platform' => 'blackberry']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('platform');
});

it('rejects an unauthenticated registration with json', function (): void {
    postJson(route('devices.register'), devicePayload())->assertUnauthorized();
});

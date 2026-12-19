<?php

declare(strict_types=1);

use App\Enums\DevicePlatformEnum;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * A valid device registration payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function apiDevicePayload(array $overrides = []): array
{
    return [
        'device_id' => 'device-'.Str::random(8),
        'token' => Str::random(120),
        'platform' => DevicePlatformEnum::cases()[0]->value,
        ...$overrides,
    ];
}

/**
 * Authenticates as a fresh user over a Sanctum bearer token, the way a mobile
 * client would — not `actingAs`, so the token guard itself is exercised.
 */
function apiBearerToken(User $user): string
{
    return $user->createToken('test-device')->plainTextToken;
}

it('rejects an unauthenticated request', function (): void {
    getJson('/api/v1/user')->assertUnauthorized();
    postJson('/api/v1/devices', apiDevicePayload())->assertUnauthorized();
});

it('rejects a bogus bearer token', function (): void {
    getJson('/api/v1/user', ['Authorization' => 'Bearer not-a-real-token'])
        ->assertUnauthorized();
});

it('returns the authenticated user over a bearer token', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', ['Authorization' => 'Bearer '.apiBearerToken($user)])
        ->assertOk()
        ->assertJson(['uuid' => $user->uuid, 'email' => $user->email])
        // The numeric key and password hash must never leak through the API.
        ->assertJsonMissingPath('id')
        ->assertJsonMissingPath('password');
});

it('registers a device and returns it as a resource', function (): void {
    $user = User::factory()->create();
    $payload = apiDevicePayload();

    $response = postJson('/api/v1/devices', $payload, [
        'Authorization' => 'Bearer '.apiBearerToken($user),
    ])->assertCreated();

    $response->assertJsonPath('data.device_id', $payload['device_id']);
    // The FCM token is a credential the client already holds; never echo it.
    expect($response->json('data'))->not->toHaveKey('token')
        ->and($response->json('data'))->not->toHaveKey('id');

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('updates rather than duplicates a device registered twice', function (): void {
    $user = User::factory()->create();
    $token = apiBearerToken($user);
    $payload = apiDevicePayload();

    postJson('/api/v1/devices', $payload, ['Authorization' => 'Bearer '.$token])->assertCreated();
    postJson('/api/v1/devices', $payload, ['Authorization' => 'Bearer '.$token])->assertOk();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('validates the registration payload', function (): void {
    $user = User::factory()->create();

    postJson('/api/v1/devices', ['device_id' => ''], ['Authorization' => 'Bearer '.apiBearerToken($user)])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['device_id', 'token', 'platform']);
});

it('lists only the caller\'s own devices', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $other->id]);

    postJson('/api/v1/devices', apiDevicePayload(), ['Authorization' => 'Bearer '.apiBearerToken($user)])
        ->assertCreated();

    getJson('/api/v1/devices', ['Authorization' => 'Bearer '.apiBearerToken($user)])
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('restores the configured default guard when guards are forgotten', function (): void {
    $configured = (require config_path('auth.php'))['defaults']['guard'];
    Auth::shouldUse('sanctum');

    forgetAuthGuards();

    expect(Auth::getDefaultDriver())->toBe($configured)->not->toBe('sanctum');
});

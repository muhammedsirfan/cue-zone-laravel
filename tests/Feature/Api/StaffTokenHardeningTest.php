<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Models\User;
use App\Support\Privacy\UserEraser;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * @return array<string, string>
 */
function staffBearer(User $user, string $name = 'staff-device'): array
{
    return ['Authorization' => 'Bearer '.$user->createToken($name)->plainTextToken];
}

it('refuses a disabled staff token on GET api/v1/user and POST api/v1/devices', function (): void {
    $user = User::factory()->create();
    $headers = staffBearer($user);

    // Flip the status without model events, so only the middleware can stop the token.
    User::query()->whereKey($user->getKey())->update(['status' => StatusEnum::Disabled->value]);

    getJson('/api/v1/user', $headers)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Your account has been disabled.')
        ->assertJsonStructure(['message', 'request_id']);

    // The first refusal deleted the presented token; a second token proves the check is per request.
    $second = staffBearer($user->refresh(), 'second-device');

    postJson('/api/v1/devices', [
        'device_id' => 'device-1',
        'token' => str_repeat('a', 120),
        'platform' => 'android',
    ], $second)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Your account has been disabled.')
        ->assertJsonStructure(['message', 'request_id']);
});

it('deletes the presented token when it refuses a disabled staff user', function (): void {
    $user = User::factory()->create();
    $headers = staffBearer($user);

    User::query()->whereKey($user->getKey())->update(['status' => StatusEnum::Disabled->value]);

    expect($user->tokens()->count())->toBe(1);

    getJson('/api/v1/user', $headers)->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

it('deletes every token of a staff user when they are disabled', function (): void {
    $user = User::factory()->create();
    staffBearer($user, 'phone');
    staffBearer($user, 'tablet');

    expect($user->tokens()->count())->toBe(2);

    $user->update(['status' => StatusEnum::Disabled->value]);

    expect($user->tokens()->count())->toBe(0);
});

it('deletes every token of a staff user when they are erased', function (): void {
    $user = User::factory()->create();
    staffBearer($user, 'phone');
    staffBearer($user, 'tablet');

    app(UserEraser::class)->erase($user);

    expect($user->tokens()->count())->toBe(0);
});

it('does not resurrect old tokens when a user is re-enabled', function (): void {
    $user = User::factory()->create();
    $old = staffBearer($user);

    $user->update(['status' => StatusEnum::Disabled->value]);
    $user->update(['status' => StatusEnum::Enabled->value]);

    getJson('/api/v1/user', $old)->assertUnauthorized();
    expect($user->tokens()->count())->toBe(0);

    // A token issued after re-enabling works.
    getJson('/api/v1/user', staffBearer($user))->assertOk();
});

it('keeps an enabled staff token working', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', staffBearer($user))
        ->assertOk()
        ->assertJson(['uuid' => $user->uuid, 'email' => $user->email]);
});

it('leaves tokens alone when an unrelated attribute of an enabled user changes', function (): void {
    $user = User::factory()->create();
    staffBearer($user);

    $user->update(['name' => 'Renamed']);

    expect($user->tokens()->count())->toBe(1);
});

it('throttles staff device registration per staff user through a named limiter', function (): void {
    $route = app('router')->getRoutes()->getByName('api.v1.devices.store');

    expect($route?->gatherMiddleware())->toContain('throttle:staff-devices')
        ->and(Illuminate\Support\Facades\RateLimiter::limiter('staff-devices'))->not->toBeNull();
});

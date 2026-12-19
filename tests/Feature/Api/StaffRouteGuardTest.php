<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Tests\Fixtures\Models\ServiceAccount;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
 * `auth:sanctum` accepts a token for any tokenable model, so the staff routes
 * must name the one model they are written for rather than exclude the ones
 * that exist today.
 */

function bearer(string $plainTextToken): array
{
    return ['Authorization' => 'Bearer '.$plainTextToken];
}

it('lets a staff user token through the staff routes', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', bearer($user->createToken('staff')->plainTextToken))
        ->assertOk()
        ->assertJson(['uuid' => $user->uuid]);
});

it('refuses a customer token on the staff routes', function (): void {
    $customer = Customer::factory()->create();

    getJson('/api/v1/user', customerHeaders($customer))->assertUnauthorized();

    forgetAuthGuards();
    postJson('/api/v1/devices', ['device_id' => 'd1', 'token' => str_repeat('a', 120), 'platform' => 'android'], customerHeaders($customer))
        ->assertUnauthorized();
});

it('refuses a token for any other tokenable model on the staff routes', function (): void {
    $account = ServiceAccount::query()->create(['name' => 'integration']);
    $headers = bearer($account->createToken('integration')->plainTextToken);

    getJson('/api/v1/user', $headers)->assertUnauthorized();

    forgetAuthGuards();
    getJson('/api/v1/devices', $headers)->assertUnauthorized();
});

it('lets a session-authenticated staff user through the staff routes', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);

    getJson('/api/v1/user')->assertOk()->assertJson(['uuid' => $user->uuid]);
    getJson('/api/v1/devices')->assertOk();
});

it('refuses an anonymous caller on the staff routes', function (): void {
    getJson('/api/v1/user')->assertUnauthorized();
});

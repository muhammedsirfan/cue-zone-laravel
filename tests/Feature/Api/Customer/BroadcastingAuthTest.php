<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;

use function Pest\Laravel\postJson;

const BROADCASTING_AUTH_URL = '/api/v1/customer/broadcasting/auth';

beforeEach(function (): void {
    // The suite boots on the `null` driver, which signs nothing; the channels
    // register on whichever driver is the default when the file loads.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);

    require base_path('routes/channels.php');
});

function channelAuthBody(string $uuid): array
{
    return ['socket_id' => '1234.5678', 'channel_name' => "private-customer.{$uuid}"];
}

it('requires a token to authorize a channel', function (): void {
    postJson(BROADCASTING_AUTH_URL, channelAuthBody(fake()->uuid()))->assertUnauthorized();
});

it('signs the callers own private channel', function (): void {
    $customer = Customer::factory()->create();

    postJson(BROADCASTING_AUTH_URL, channelAuthBody($customer->uuid), customerHeaders($customer))
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

it('refuses another customers channel', function (): void {
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();

    postJson(BROADCASTING_AUTH_URL, channelAuthBody($other->uuid), customerHeaders($customer))->assertForbidden();
});

it('rejects a channel that is not a private customer channel', function (string $channel): void {
    $customer = Customer::factory()->create();

    postJson(BROADCASTING_AUTH_URL, ['socket_id' => '1234.5678', 'channel_name' => $channel], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('channel_name');
})->with([
    'staff per-user' => 'private-App.Models.User.1',
    'staff entity' => 'private-entity.devices',
    'unknown' => 'private-anything',
    'presence' => 'presence-customer.'.'7f9c24e8-3b1a-4c55-9d27-0a1b2c3d4e5f',
]);

it('rejects a malformed socket id', function (): void {
    $customer = Customer::factory()->create();

    postJson(BROADCASTING_AUTH_URL, ['socket_id' => 'bad', 'channel_name' => 'private-customer.'.$customer->uuid], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('socket_id');
});

it('refuses a disabled customer on the web broadcasting endpoint', function (): void {
    $customer = Customer::factory()->inactive()->create();

    postJson('/broadcasting/auth', channelAuthBody($customer->uuid), customerHeaders($customer))->assertForbidden();
});

it('refuses a customer token without the customer ability on the web broadcasting endpoint', function (): void {
    $customer = Customer::factory()->create();
    $token = $customer->createToken('limited', ['other'])->plainTextToken;

    postJson('/broadcasting/auth', channelAuthBody($customer->uuid), ['Authorization' => 'Bearer '.$token])->assertForbidden();
});

it('refuses a presence channel for a customer token on the web broadcasting endpoint', function (): void {
    $customer = Customer::factory()->create();

    postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "presence-customer.{$customer->uuid}"], customerHeaders($customer))
        ->assertForbidden();
});

it('signs an active customers private channel on the web broadcasting endpoint', function (): void {
    $customer = Customer::factory()->create();

    postJson('/broadcasting/auth', channelAuthBody($customer->uuid), customerHeaders($customer))->assertOk();
});

it('refuses a staff token', function (): void {
    $staff = User::factory()->create();

    postJson(BROADCASTING_AUTH_URL, channelAuthBody(fake()->uuid()), ['Authorization' => 'Bearer '.$staff->createToken('device')->plainTextToken])
        ->assertUnauthorized();
});

it('validates the handshake fields', function (): void {
    $customer = Customer::factory()->create();

    postJson(BROADCASTING_AUTH_URL, [], customerHeaders($customer))->assertUnprocessable();
});

it('refuses a staff web session on the web endpoint for a customer channel', function (): void {
    $customer = Customer::factory()->create();

    test()->actingAs(User::factory()->create())
        ->postJson('/broadcasting/auth', channelAuthBody($customer->uuid))
        ->assertForbidden();
});

it('refuses a staff Sanctum token on both endpoints', function (string $url): void {
    $customer = Customer::factory()->create();
    $headers = ['Authorization' => 'Bearer '.User::factory()->create()->createToken('device')->plainTextToken];

    $status = postJson($url, channelAuthBody($customer->uuid), $headers)->status();

    expect($status)->toBeIn([401, 403]);
})->with(['api' => BROADCASTING_AUTH_URL, 'web' => '/broadcasting/auth']);

it('refuses customer A on customer B\'s channel on both endpoints', function (string $url): void {
    $a = Customer::factory()->create();
    $b = Customer::factory()->create();

    postJson($url, channelAuthBody($b->uuid), customerHeaders($a))->assertForbidden();
})->with(['api' => BROADCASTING_AUTH_URL, 'web' => '/broadcasting/auth']);

it('refuses a customer token on the staff per-user channel on the web endpoint', function (): void {
    $customer = Customer::factory()->create();
    $staff = User::factory()->create(['id' => $customer->id]);

    postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-App.Models.User.{$staff->id}"], customerHeaders($customer))
        ->assertForbidden();
});

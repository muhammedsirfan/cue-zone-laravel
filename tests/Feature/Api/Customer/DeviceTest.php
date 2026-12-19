<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Models\User;
use App\Support\Fcm\FcmService;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerDevicePayload(array $overrides = []): array
{
    return [
        'device_id' => 'device-'.Str::random(8),
        'token' => Str::random(120),
        'platform' => 'android',
        ...$overrides,
    ];
}

it('registers a device and returns it as a resource', function (): void {
    $customer = Customer::factory()->create();
    $payload = customerDevicePayload();

    $response = postJson('/api/v1/customer/devices', $payload, customerHeaders($customer))
        ->assertCreated()
        ->assertJsonPath('data.device_id', $payload['device_id'])
        ->assertJsonPath('data.platform', 'android');

    expect($response->json('data'))->not->toHaveKey('token')
        ->and($response->json('data'))->not->toHaveKey('token_hash')
        ->and($response->json('data'))->not->toHaveKey('id')
        ->and(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('updates rather than duplicates a device registered twice', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $payload = customerDevicePayload();

    postJson('/api/v1/customer/devices', $payload, $headers)->assertCreated();
    postJson('/api/v1/customer/devices', $payload, $headers)->assertOk();

    expect(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('replaces the token when the same install rotates it', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $payload = customerDevicePayload();

    postJson('/api/v1/customer/devices', $payload, $headers)->assertCreated();
    $rotated = Str::random(120);
    postJson('/api/v1/customer/devices', [...$payload, 'token' => $rotated], $headers)->assertOk();

    $device = CustomerDevice::query()->where('customer_id', $customer->id)->sole();

    expect($device->token)->toBe($rotated)
        ->and($device->token_hash)->toBe(CustomerDevice::hashToken($rotated));
});

it('moves a token to the customer who registers it now', function (): void {
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();
    $token = Str::random(120);

    postJson('/api/v1/customer/devices', customerDevicePayload(['device_id' => 'a1', 'token' => $token]), customerHeaders($first))
        ->assertCreated();

    forgetAuthGuards();
    postJson('/api/v1/customer/devices', customerDevicePayload(['device_id' => 'b1', 'token' => $token]), customerHeaders($second))
        ->assertCreated();

    expect(CustomerDevice::query()->where('customer_id', $first->id)->count())->toBe(0)
        ->and(CustomerDevice::query()->where('customer_id', $second->id)->count())->toBe(1);
});

it('subscribes the device to topics chosen by the server, never by the payload', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $payload = customerDevicePayload(['topics' => ['hacker-topic']]);

    postJson('/api/v1/customer/devices', $payload, customerHeaders($customer))->assertCreated();

    $device = CustomerDevice::query()->where('customer_id', $customer->id)->sole();

    expect(messagingSpy()->topicSubscriptions)->not->toBeEmpty()
        ->and(messagingSpy()->topicSubscriptions[0]['tokens'])->toBe([$payload['token']])
        ->and($device->topics)->not->toContain('hacker-topic')
        ->and($device->topics)->not->toBeEmpty();
});

it('validates the registration payload', function (): void {
    postJson('/api/v1/customer/devices', ['device_id' => ''], customerHeaders(Customer::factory()->create()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['device_id', 'token', 'platform']);

    forgetAuthGuards();
    postJson('/api/v1/customer/devices', customerDevicePayload(['platform' => 'toaster']), customerHeaders(Customer::factory()->create()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('platform');
});

it('lists only the callers devices', function (): void {
    $customer = Customer::factory()->create();
    CustomerDevice::factory()->create(['customer_id' => $customer->id]);
    CustomerDevice::factory()->create(['customer_id' => Customer::factory()->create()->id]);

    getJson('/api/v1/customer/devices', customerHeaders($customer))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.token');
});

it('unregisters a device and drops its topic subscriptions', function (): void {
    fakeMessaging();
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $payload = customerDevicePayload();

    postJson('/api/v1/customer/devices', $payload, $headers)->assertCreated();

    deleteJson('/api/v1/customer/devices/'.$payload['device_id'], [], $headers)->assertNoContent();

    expect(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(0)
        ->and(messagingSpy()->topicUnsubscriptions)->not->toBeEmpty();
});

it('cannot unregister another customers device', function (): void {
    $customer = Customer::factory()->create();
    $foreign = CustomerDevice::factory()->create(['customer_id' => Customer::factory()->create()->id]);

    deleteJson('/api/v1/customer/devices/'.$foreign->device_id, [], customerHeaders($customer))->assertNotFound();
    deleteJson('/api/v1/customer/devices/does-not-exist', [], customerHeaders($customer))->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});

it('refuses staff tokens and anonymous callers', function (): void {
    $user = User::factory()->create();
    $staff = ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken];

    getJson('/api/v1/customer/devices')->assertUnauthorized();
    getJson('/api/v1/customer/devices', $staff)->assertUnauthorized();
    postJson('/api/v1/customer/devices', customerDevicePayload(), $staff)->assertUnauthorized();
});

it('replays a repeated registration that carries the same Idempotency-Key', function (): void {
    $customer = Customer::factory()->create();
    $headers = [...customerHeaders($customer), 'Idempotency-Key' => 'reg-1'];
    $payload = customerDevicePayload();

    $first = postJson('/api/v1/customer/devices', $payload, $headers)->assertCreated();
    $second = postJson('/api/v1/customer/devices', $payload, $headers)
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and(CustomerDevice::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('throttles registration to thirty a minute per customer', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);
    $payload = customerDevicePayload();

    foreach (range(1, 30) as $ignored) {
        postJson('/api/v1/customer/devices', $payload, $headers)->assertSuccessful();
    }

    postJson('/api/v1/customer/devices', $payload, $headers)->assertStatus(429);
});

it('routes push only to the pushable devices of an active customer', function (): void {
    $customer = Customer::factory()->create();
    $live = CustomerDevice::factory()->create(['customer_id' => $customer->id]);
    CustomerDevice::factory()->muted()->create(['customer_id' => $customer->id]);
    CustomerDevice::factory()->failed()->create(['customer_id' => $customer->id]);
    CustomerDevice::factory()->inactive()->create(['customer_id' => $customer->id]);

    expect($customer->routeNotificationForFcm())->toBe([$live->token]);

    $customer->update(['status' => 0]);

    expect($customer->fresh()->routeNotificationForFcm())->toBe([]);
});

it('retires a dead token in the customer device table', function (): void {
    $device = CustomerDevice::factory()->create();

    expect(app(FcmService::class)->retireDeadTokens([$device->token]))->toBe(1)
        ->and($device->fresh()->failed_at)->not->toBeNull();
});

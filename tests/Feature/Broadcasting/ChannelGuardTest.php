<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    // Same swap as BroadcastTest: callbacks register on the driver that is the
    // default when routes/channels.php runs, and the suite boots on `null`.
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-id',
    ]);

    require base_path('routes/channels.php');

    // A project's token-authenticated broadcasting endpoint: `auth:sanctum` makes
    // sanctum the default guard, so only a channel's own `guards` option keeps a
    // customer token away from the staff callbacks.
    Route::middleware(['api', 'auth:sanctum'])->post('api/_probe/broadcasting/auth', static fn (Request $request) => Broadcast::auth($request));
});

/**
 * A customer whose numeric id is also a staff user's id: the collision a
 * channel callback that ignores the guard would mistake for the same person.
 *
 * @return array{0: User, 1: Customer}
 */
function collidingStaffAndCustomer(): array
{
    $customer = Customer::factory()->create();
    $staff = User::factory()->create(['id' => $customer->id]);

    return [$staff, $customer];
}

it('declares the web guard on every staff channel and sanctum on the customer one', function (): void {
    $options = (fn (): array => $this->channelOptions)->call(Broadcast::driver());

    $staffChannels = array_diff_key($options, ['customer.{uuid}' => true]);

    expect(Broadcast::driver())->toBeInstanceOf(Broadcaster::class)
        ->and($staffChannels)->not->toBeEmpty()
        ->and(array_map(static fn (array $channel): mixed => $channel['guards'] ?? null, $staffChannels))
        ->each->toBe(['web'])
        ->and($options['customer.{uuid}']['guards'])->toBe(['sanctum']);
});

it('refuses a customer token on the staff per-user channel, even with a colliding id', function (): void {
    [$staff, $customer] = collidingStaffAndCustomer();

    postJson('/api/_probe/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$staff->id}",
    ], customerHeaders($customer))->assertForbidden();
});

it('refuses a customer token on a staff entity channel', function (): void {
    [, $customer] = collidingStaffAndCustomer();

    postJson('/api/_probe/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.devices',
    ], customerHeaders($customer))->assertForbidden();
});

it('still authorizes the signed-in staff user on their own channel', function (): void {
    $user = User::factory()->create();

    actingAs($user);

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$user->id}",
    ])->assertOk();
});

it('still authorizes the signed-in staff user on an entity channel they can read', function (): void {
    actingAsAdmin();

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.devices',
    ])->assertOk();
});

it('refuses a staff user on another user\'s channel and on an entity they cannot read', function (): void {
    $user = adminUserWith([]);
    $other = User::factory()->create();

    actingAs($user);

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$other->id}",
    ])->assertForbidden();

    postJson('/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => 'private-entity.devices',
    ])->assertForbidden();
});

it('refuses a customer token on every staff channel, colliding id or not', function (string $channel): void {
    $customer = Customer::factory()->create();

    postJson('/api/_probe/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => str_replace('{id}', (string) $customer->id, $channel),
    ], customerHeaders($customer))->assertForbidden();
})->with([
    'per-user' => 'private-App.Models.User.{id}',
    'entity' => 'private-entity.devices',
]);

it('refuses a staff Sanctum token on the token endpoint, because staff channels name the web guard', function (): void {
    $staff = User::factory()->create();

    postJson('/api/_probe/broadcasting/auth', [
        'socket_id' => '1234.1234',
        'channel_name' => "private-App.Models.User.{$staff->id}",
    ], ['Authorization' => 'Bearer '.$staff->createToken('device')->plainTextToken])->assertForbidden();
});

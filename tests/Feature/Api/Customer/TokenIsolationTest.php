<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    Route::middleware(['api', 'auth:sanctum', 'customer'])
        ->get('api/v1/_probe/customer', fn (Request $request) => response()->json(['uuid' => $request->user()->uuid]));
});

it('lets a customer token through the customer guard', function (): void {
    $customer = Customer::factory()->create();

    getJson('/api/v1/_probe/customer', customerHeaders($customer))
        ->assertOk()
        ->assertJsonPath('uuid', $customer->uuid);
});

it('refuses a staff token on a customer route', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/_probe/customer', ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('refuses a customer token on the staff routes', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    getJson('/api/v1/user', $headers)->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');

    forgetAuthGuards();
    getJson('/api/v1/devices', $headers)->assertUnauthorized();

    forgetAuthGuards();
    postJson('/api/v1/devices', ['device_id' => 'd1', 'token' => Str::random(120), 'platform' => 'android'], $headers)
        ->assertUnauthorized();
});

it('keeps the staff routes working for staff tokens', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken])
        ->assertOk()
        ->assertJson(['uuid' => $user->uuid, 'email' => $user->email]);
});

it('refuses a customer token that lacks the customer ability', function (): void {
    $customer = Customer::factory()->create();
    $plain = $customer->createToken('other', ['something-else'])->plainTextToken;

    getJson('/api/v1/_probe/customer', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
});

it('refuses an unauthenticated request with the standard body', function (): void {
    getJson('/api/v1/_probe/customer')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.')
        ->assertJsonStructure(['message', 'request_id']);
});

it('stops honouring the token of a customer disabled after login', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    getJson('/api/v1/_probe/customer', $headers)->assertOk();

    $customer->update(['status' => 0]);
    forgetAuthGuards();

    getJson('/api/v1/_probe/customer', $headers)->assertUnauthorized();
});

it('stops honouring the token of an erased customer', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    $customer->forceFill(['erased_at' => now()])->save();

    getJson('/api/v1/_probe/customer', $headers)->assertUnauthorized();
});

it('stops honouring the token of a soft-deleted customer', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    $customer->delete();

    getJson('/api/v1/_probe/customer', $headers)->assertUnauthorized();
});

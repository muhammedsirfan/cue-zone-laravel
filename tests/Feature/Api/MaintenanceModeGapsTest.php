<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    config(['mobile.maintenance' => ['active' => true, 'message' => 'Back at noon']]);
});

it('answers 503 for an expired customer token instead of 401', function (): void {
    $token = Customer::factory()->create()->createToken('d', ['customer']);
    $token->accessToken->forceFill(['expires_at' => now()->subMinute()])->save();

    getJson('/api/v1/customer/me', ['Authorization' => 'Bearer '.$token->plainTextToken])
        ->assertStatus(503)
        ->assertHeader('X-Maintenance-Mode', 'true')
        ->assertJsonPath('code', 'maintenance');
});

it('answers 503 for a garbage token and for no token', function (): void {
    getJson('/api/v1/customer/me', ['Authorization' => 'Bearer nope'])->assertStatus(503);
    getJson('/api/v1/customer/me')->assertStatus(503);
});

it('answers 503 on the demo notes routes', function (): void {
    getJson('/api/v1/customer/notes', customerHeaders(Customer::factory()->create()))
        ->assertStatus(503)
        ->assertJsonPath('maintenance', true);
})->group('demo'); // The notes routes were demo code that foundation:init removed.

it('leaves staff api routes alone', function (): void {
    $user = User::factory()->create();

    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken])
        ->assertOk()
        ->assertHeaderMissing('X-Maintenance-Mode');
});

it('falls back to the translated message when the configured one is blank', function (): void {
    config(['mobile.maintenance.message' => '']);

    postJson('/api/v1/customer/auth/login', ['email' => 'a@example.com', 'password' => 'x'])
        ->assertStatus(503)
        ->assertJsonPath('message', __('api.maintenance'));
});

it('answers in Arabic for an Arabic Accept-Language', function (): void {
    config(['mobile.maintenance.message' => null]);

    postJson('/api/v1/customer/auth/login', ['email' => 'a@example.com', 'password' => 'x'], ['Accept-Language' => 'ar'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'التطبيق متوقف للصيانة. يرجى المحاولة لاحقاً.');
});

it('keeps the configured message even when the request asks for Arabic', function (): void {
    postJson('/api/v1/customer/auth/login', ['email' => 'a@example.com', 'password' => 'x'], ['Accept-Language' => 'ar'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'Back at noon');
});

it('does not log the maintenance 503', function (): void {
    Log::spy();

    postJson('/api/v1/customer/auth/login', ['email' => 'a@example.com', 'password' => 'x'])->assertStatus(503);

    Log::shouldNotHaveReceived('error');
});

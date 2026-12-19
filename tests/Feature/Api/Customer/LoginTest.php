<?php

declare(strict_types=1);

use App\Models\Customer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\postJson;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function customerLoginPayload(Customer $customer, array $overrides = []): array
{
    return ['email' => $customer->email, 'password' => 'password', 'device_name' => 'Pixel 9', ...$overrides];
}

it('signs a customer in and returns a token and the customer', function (): void {
    $customer = Customer::factory()->create();

    $response = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))
        ->assertOk()
        ->assertJsonPath('data.customer.uuid', $customer->uuid)
        ->assertJsonPath('data.customer.email', $customer->email)
        ->assertJsonMissingPath('data.customer.id')
        ->assertJsonMissingPath('data.customer.password');

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();

    $token = $customer->tokens()->sole();

    expect($token->name)->toBe('Pixel 9')
        ->and($token->abilities)->toBe(['customer'])
        ->and($token->tokenable_type)->toBe(Customer::class);
});

it('issues a token that authenticates, and logout revokes it', function (): void {
    $customer = Customer::factory()->create();
    $token = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->json('data.token');

    forgetAuthGuards();
    postJson('/api/v1/customer/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertNoContent();

    expect($customer->tokens()->count())->toBe(0);

    forgetAuthGuards();
    postJson('/api/v1/customer/auth/logout', [], ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
});

it('only ends the token it was called with', function (): void {
    $customer = Customer::factory()->create();
    customerToken($customer, 'Tablet');

    forgetAuthGuards();
    postJson('/api/v1/customer/auth/logout', [], customerHeaders($customer, 'Phone'))->assertNoContent();

    expect($customer->tokens()->pluck('name')->all())->toBe(['Tablet']);
});

it('rejects a wrong password with the same error as an unknown email', function (): void {
    $customer = Customer::factory()->create();

    $wrong = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['password' => 'nope']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
    $unknown = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['email' => 'ghost@example.com']))
        ->assertUnprocessable();

    expect($wrong->json('errors.email'))->toBe($unknown->json('errors.email'))
        ->and($customer->tokens()->count())->toBe(0);
});

it('treats a disabled customer exactly like a wrong password', function (): void {
    $customer = Customer::factory()->inactive()->create();
    $wrong = Customer::factory()->create();

    $disabled = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->assertUnprocessable();
    $reference = postJson('/api/v1/customer/auth/login', customerLoginPayload($wrong, ['password' => 'nope']))->assertUnprocessable();

    expect($disabled->json('errors.email'))->toBe($reference->json('errors.email'))
        ->and($customer->tokens()->count())->toBe(0);
});

it('refuses an erased customer', function (): void {
    $customer = Customer::factory()->create(['erased_at' => now()]);

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->assertUnprocessable();
});

it('logs in with an email typed in another case', function (): void {
    $customer = Customer::factory()->create(['email' => 'john@example.com']);

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['email' => 'JOHN@Example.COM']))
        ->assertOk()
        ->assertJsonPath('data.customer.uuid', $customer->uuid);
});

it('locks out after five failures, even for the right password', function (): void {
    $customer = Customer::factory()->create();

    foreach (range(1, 5) as $ignored) {
        postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['password' => 'wrong']))->assertUnprocessable();
    }

    $response = postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect($response->json('errors.email.0'))->toContain('Too many login attempts')
        ->and($customer->tokens()->count())->toBe(0);
});

it('clears the failure counter after a successful login', function (): void {
    $customer = Customer::factory()->create();

    foreach (range(1, 4) as $ignored) {
        postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['password' => 'wrong']))->assertUnprocessable();
    }

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->assertOk();

    foreach (range(1, 4) as $ignored) {
        postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['password' => 'wrong']))->assertUnprocessable();
    }

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->assertOk();
});

it('does not share a lockout with the staff login', function (): void {
    $customer = Customer::factory()->create(['email' => 'same@example.com']);

    foreach (range(1, 5) as $ignored) {
        postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['password' => 'wrong']))->assertUnprocessable();
    }

    // The staff limiter key is `email|ip`; the customer key carries a prefix.
    expect(RateLimiter::attempts('same@example.com|127.0.0.1'))->toBe(0);
});

it('stops one address from spraying twenty-one different emails', function (): void {
    // The route's own `mobile-auth` limiter is 10/min per IP, so it is widened
    // to leave the trait's per-IP ceiling as the only limit under test.
    RateLimiter::for('mobile-auth', fn (): Limit => Limit::perMinute(100));

    $spray = fn (string $email) => postJson('/api/v1/customer/auth/login', ['email' => $email, 'password' => 'wrong', 'device_name' => 'Pixel 9']);

    foreach (range(1, 20) as $attempt) {
        $spray("sprayed-{$attempt}@example.com")->assertUnprocessable();
    }

    $response = $spray('sprayed-21@example.com')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    expect($response->json('errors.email.0'))->toContain('Too many login attempts');
});

it('validates the payload', function (): void {
    postJson('/api/v1/customer/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password', 'device_name']);

    $customer = Customer::factory()->create();

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer, ['device_name' => str_repeat('x', 121)]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('device_name');
});

it('stores a supported Accept-Language on the customer', function (): void {
    config(['mobile.locales' => ['en', 'ar']]);
    $customer = Customer::factory()->create();

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer), ['Accept-Language' => 'ar-SA,ar;q=0.9'])->assertOk();

    expect($customer->fresh()->locale)->toBe('ar');
});

it('leaves the locale alone for an unsupported language', function (): void {
    config(['mobile.locales' => ['en']]);
    $customer = Customer::factory()->create();

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer), ['Accept-Language' => 'xx-YY'])->assertOk();

    expect($customer->fresh()->locale)->toBeNull();
});

it('records the login in the security audit without the password', function (): void {
    $customer = Customer::factory()->create();

    postJson('/api/v1/customer/auth/login', customerLoginPayload($customer))->assertOk();

    $audit = Audit::query()
        ->where('event', 'customer.login')
        ->where('auditable_type', Customer::class)
        ->where('auditable_id', $customer->id)
        ->sole();

    expect($audit->new_values)->toBe(['device_name' => 'Pixel 9']);
});

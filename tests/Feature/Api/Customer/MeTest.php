<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

it('requires a customer token', function (): void {
    getJson('/api/v1/customer/me')->assertUnauthorized();
});

it('returns the customer as a resource', function (): void {
    $customer = Customer::factory()->create();

    getJson('/api/v1/customer/me', customerHeaders($customer))
        ->assertOk()
        ->assertJsonPath('data.uuid', $customer->uuid)
        ->assertJsonPath('data.name', $customer->name)
        ->assertJsonStructure(['data' => ['uuid', 'name', 'email', 'email_verified_at', 'locale', 'created_at']])
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.status');
});

it('updates the name', function (): void {
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/me', ['name' => 'New Name'], customerHeaders($customer))
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');

    expect($customer->fresh()->name)->toBe('New Name');
});

it('stores a changed email lowercase and clears its verification', function (): void {
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/me', ['email' => 'New.Address@Example.com', 'current_password' => 'password'], customerHeaders($customer))
        ->assertOk()
        ->assertJsonPath('data.email', 'new.address@example.com')
        ->assertJsonPath('data.email_verified_at', null);

    expect($customer->fresh()->email_verified_at)->toBeNull();
});

it('refuses an email change without the current password', function (): void {
    $customer = Customer::factory()->create();
    $email = $customer->email;

    patchJson('/api/v1/customer/me', ['email' => 'new.address@example.com'], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $fresh = $customer->fresh();

    expect($fresh->email)->toBe($email)
        ->and($fresh->email_verified_at)->not->toBeNull();
});

it('refuses an email change with the wrong current password', function (): void {
    $customer = Customer::factory()->create();
    $email = $customer->email;

    patchJson('/api/v1/customer/me', [
        'email' => 'new.address@example.com',
        'current_password' => 'not-my-password',
    ], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    $fresh = $customer->fresh();

    expect($fresh->email)->toBe($email)
        ->and($fresh->email_verified_at)->not->toBeNull();
});

it('never stores the current password it checked', function (): void {
    $customer = Customer::factory()->create();
    $hash = $customer->password;

    patchJson('/api/v1/customer/me', [
        'email' => 'new.address@example.com',
        'current_password' => 'password',
    ], customerHeaders($customer))->assertOk();

    expect($customer->fresh()->password)->toBe($hash);
});

it('keeps the verification when the email is unchanged, even in another case', function (): void {
    $customer = Customer::factory()->create(['email' => 'same@example.com']);
    $headers = customerHeaders($customer);

    patchJson('/api/v1/customer/me', ['email' => 'same@example.com'], $headers)->assertOk();
    patchJson('/api/v1/customer/me', ['email' => 'SAME@Example.COM'], $headers)->assertOk();

    expect($customer->fresh()->email_verified_at)->not->toBeNull();
});

it('rejects an email another customer holds, whatever its case', function (): void {
    Customer::factory()->create(['email' => 'taken@example.com']);
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/me', ['email' => 'TAKEN@example.com', 'current_password' => 'password'], customerHeaders($customer))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('allows an email that only a staff user holds', function (): void {
    User::factory()->create(['email' => 'staff@example.com']);
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/me', ['email' => 'staff@example.com', 'current_password' => 'password'], customerHeaders($customer))->assertOk();
});

it('treats an empty body as no change', function (): void {
    $customer = Customer::factory()->create(['name' => 'Keep Me']);

    patchJson('/api/v1/customer/me', [], customerHeaders($customer))->assertOk()->assertJsonPath('data.name', 'Keep Me');
});

it('rejects a blank name or email and an oversized name', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    patchJson('/api/v1/customer/me', ['email' => null], $headers)->assertUnprocessable()->assertJsonValidationErrors('email');
    patchJson('/api/v1/customer/me', ['name' => ''], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
    patchJson('/api/v1/customer/me', ['name' => str_repeat('x', 256)], $headers)->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('ignores fields the customer may not set', function (): void {
    $customer = Customer::factory()->create();

    patchJson('/api/v1/customer/me', ['name' => 'Ok', 'status' => 0, 'locale' => 'zz', 'password' => 'hacked-123'], customerHeaders($customer))
        ->assertOk();

    $fresh = $customer->fresh();

    expect($fresh->status)->toBe(1)
        ->and($fresh->locale)->toBeNull()
        ->and(Hash::check('password', $fresh->password))->toBeTrue();
});

it('changes the password and revokes every other token', function (): void {
    $customer = Customer::factory()->create();
    $tablet = customerToken($customer, 'Tablet');
    $phone = customerHeaders($customer, 'Phone');

    putJson('/api/v1/customer/me/password', [
        'current_password' => 'password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ], $phone)->assertNoContent();

    expect(Hash::check('new-password-123', $customer->fresh()->password))->toBeTrue()
        ->and($customer->tokens()->pluck('name')->all())->toBe(['Phone']);

    forgetAuthGuards();
    getJson('/api/v1/customer/me', ['Authorization' => 'Bearer '.$tablet])->assertUnauthorized();

    forgetAuthGuards();
    getJson('/api/v1/customer/me', $phone)->assertOk();

    postJson('/api/v1/customer/auth/login', ['email' => $customer->email, 'password' => 'password', 'device_name' => 'x'])
        ->assertUnprocessable();
});

it('rejects a wrong current password and a mismatched confirmation', function (): void {
    $customer = Customer::factory()->create();
    $headers = customerHeaders($customer);

    putJson('/api/v1/customer/me/password', [
        'current_password' => 'not-my-password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('current_password');

    putJson('/api/v1/customer/me/password', [
        'current_password' => 'password',
        'password' => 'new-password-123',
        'password_confirmation' => 'different-123',
    ], $headers)->assertUnprocessable()->assertJsonValidationErrors('password');

    expect(Hash::check('password', $customer->fresh()->password))->toBeTrue();
});

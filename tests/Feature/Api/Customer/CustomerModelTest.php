<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

it('creates an enabled, verified customer keyed by uuid', function (): void {
    $customer = Customer::factory()->create();

    expect(Str::isUuid($customer->uuid))->toBeTrue()
        ->and($customer->getRouteKeyName())->toBe('uuid')
        ->and($customer->isActive())->toBeTrue()
        ->and($customer->email_verified_at)->not->toBeNull();
});

it('hashes the password on assignment', function (): void {
    $customer = Customer::factory()->create(['password' => 'plain-secret-1']);

    expect($customer->password)->not->toBe('plain-secret-1')
        ->and(Hash::check('plain-secret-1', $customer->password))->toBeTrue();
});

it('never serialises the numeric id, password or remember token', function (): void {
    $keys = array_keys(Customer::factory()->create()->toArray());

    expect($keys)->not->toContain('id')
        ->and($keys)->not->toContain('password')
        ->and($keys)->not->toContain('remember_token');
});

it('is inactive when disabled or erased', function (): void {
    expect(Customer::factory()->inactive()->create()->isActive())->toBeFalse()
        ->and(Customer::factory()->create(['erased_at' => now()])->isActive())->toBeFalse();
});

it('soft deletes', function (): void {
    $customer = Customer::factory()->create();
    $customer->delete();

    expect(Customer::query()->count())->toBe(0)
        ->and(Customer::withTrashed()->count())->toBe(1);
});

it('lets a customer and a staff user share an email address', function (): void {
    User::factory()->create(['email' => 'shared@example.com']);

    expect(Customer::factory()->create(['email' => 'shared@example.com'])->email)->toBe('shared@example.com');
});

it('keeps customer emails unique among customers', function (): void {
    $customer = Customer::factory()->create();

    expect(fn () => Customer::factory()->create(['email' => $customer->email]))
        ->toThrow(QueryException::class);
});

it('configures the customers provider and broker', function (): void {
    expect(config('auth.providers.customers.driver'))->toBe('eloquent')
        ->and(config('auth.providers.customers.model'))->toBe(Customer::class)
        ->and(config('auth.passwords.customers.provider'))->toBe('customers')
        ->and(config('auth.passwords.customers.table'))->toBe('customer_password_reset_tokens')
        ->and(config('auth.passwords.customers.expire'))->toBe(60)
        ->and(config('auth.passwords.customers.throttle'))->toBe(60);
});

it('keeps customer reset tokens apart from staff reset tokens', function (): void {
    $email = 'overlap@example.com';
    $customer = Customer::factory()->create(['email' => $email]);
    $user = User::factory()->create(['email' => $email]);

    Password::broker('customers')->createToken($customer);

    expect(DB::table('customer_password_reset_tokens')->where('email', $email)->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->where('email', $email)->count())->toBe(0);

    Password::broker('users')->createToken($user);

    expect(DB::table('customer_password_reset_tokens')->where('email', $email)->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->where('email', $email)->count())->toBe(1);
});

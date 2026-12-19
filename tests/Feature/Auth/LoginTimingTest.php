<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\postJson;

/*
 * A wrong password costs one bcrypt check. An unknown address that skipped the
 * check would answer measurably faster and reveal which addresses have accounts.
 */

function staffLogin(string $email, string $password): Illuminate\Testing\TestResponse
{
    return test()->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

function customerLogin(string $email, string $password): Illuminate\Testing\TestResponse
{
    return postJson('/api/v1/customer/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'Pixel']);
}

it('checks one dummy hash for an unknown staff email', function (): void {
    staffLogin('warm-up@example.com', 'x');

    Hash::spy();

    staffLogin('ghost@example.com', 'x');

    Hash::shouldHaveReceived('check')->once();
    Hash::shouldNotHaveReceived('make');
});

it('checks one dummy hash for an unknown customer email', function (): void {
    customerLogin('warm-up@example.com', 'x');

    Hash::spy();

    customerLogin('ghost@example.com', 'x');

    Hash::shouldHaveReceived('check')->once();
    Hash::shouldNotHaveReceived('make');
});

it('checks the dummy hash against the submitted password', function (): void {
    staffLogin('warm-up@example.com', 'x');

    Hash::spy();

    staffLogin('ghost@example.com', 'submitted-password');

    Hash::shouldHaveReceived('check')->withArgs(fn (string $value): bool => $value === 'submitted-password')->once();
});

it('does not check the dummy hash for a known email', function (): void {
    $user = User::factory()->create();

    Hash::spy();

    staffLogin($user->email, 'wrong-password');

    Hash::shouldNotHaveReceived('check');
});

it('answers an unknown staff email exactly like a wrong password', function (): void {
    $user = User::factory()->create();

    $wrong = staffLogin($user->email, 'wrong-password');
    $unknown = staffLogin('ghost@example.com', 'wrong-password');

    expect($unknown->status())->toBe($wrong->status())
        ->and($unknown->headers->get('Location'))->toBe($wrong->headers->get('Location'));

    $wrong->assertSessionHasErrors(['email' => __('auth.failed')]);
    $unknown->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('answers an unknown customer email exactly like a wrong password', function (): void {
    $customer = Customer::factory()->create();

    $wrong = customerLogin($customer->email, 'wrong-password');
    $unknown = customerLogin('ghost@example.com', 'wrong-password');

    expect($unknown->status())->toBe($wrong->status())
        ->and($unknown->json('errors'))->toBe($wrong->json('errors'))
        ->and($unknown->json('message'))->toBe($wrong->json('message'));
});

it('creates the dummy hash once and caches it', function (): void {
    $hash = Hash::make('timing-equaliser');
    Cache::flush();

    Hash::shouldReceive('make')->once()->andReturn($hash);
    Hash::shouldReceive('check')->twice()->with('x', $hash)->andReturn(false);

    staffLogin('first@example.com', 'x');
    staffLogin('second@example.com', 'x');
});

/*
 * The facade spy above cannot see the provider's own hasher, so these swap the
 * bcrypt driver for one that counts every check, whichever path makes it.
 */
function countHashChecks(Closure $attempt): int
{
    $hasher = new class extends Illuminate\Hashing\BcryptHasher
    {
        public int $checks = 0;

        public function check(#[SensitiveParameter] $value, $hashedValue, array $options = []): bool
        {
            $this->checks++;

            return parent::check($value, $hashedValue, $options);
        }
    };

    $manager = app('hash');
    $manager->forgetDrivers();
    $manager->extend('bcrypt', fn (): Illuminate\Hashing\BcryptHasher => $hasher);

    $attempt();

    return $hasher->checks;
}

it('runs exactly one hash check for an unknown email, a wrong password and a disabled account', function (string $login, string $model): void {
    $known = $model::factory()->create();
    $disabled = $model::factory()->inactive()->create();

    $login('warm-up@example.com', 'x');

    $unknown = countHashChecks(fn () => $login('ghost@example.com', 'x'));
    $wrong = countHashChecks(fn () => $login($known->email, 'wrong-password'));
    $off = countHashChecks(fn () => $login($disabled->email, 'password'));
    expect([$unknown, $wrong, $off])->toBe([1, 1, 1]);
})->with([
    'staff' => ['staffLogin', User::class],
    'customer' => ['customerLogin', Customer::class],
]);

it('refuses a disabled account exactly like a wrong password', function (): void {
    $disabled = User::factory()->inactive()->create();

    $response = staffLogin($disabled->email, 'password');

    $response->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

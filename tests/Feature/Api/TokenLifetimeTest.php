<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\User;
use App\Support\Identity\TokenLifetime;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Fixtures\Models\ServiceAccount;

use function Pest\Laravel\getJson;

/** Sets the clock fields a token carries, as if it had been issued and last used that long ago. */
function ageToken(NewAccessToken $token, int $createdDaysAgo, ?int $usedDaysAgo = null): NewAccessToken
{
    $token->accessToken->forceFill([
        'created_at' => now()->subDays($createdDaysAgo),
        'last_used_at' => $usedDaysAgo === null ? null : now()->subDays($usedDaysAgo),
    ])->save();

    return $token;
}

function customerNewToken(Customer $customer): NewAccessToken
{
    return $customer->createToken('device', ['customer']);
}

function callMe(NewAccessToken $token): Illuminate\Testing\TestResponse
{
    forgetAuthGuards();

    return getJson('/api/v1/customer/me', ['Authorization' => 'Bearer '.$token->plainTextToken]);
}

beforeEach(function (): void {
    config([
        'sanctum.expiration' => null,
        'security.tokens.idle_days' => 90,
        'security.tokens.max_days' => null,
        'security.tokens.staff_minutes' => 43200,
    ]);
});

it('keeps a customer token alive past the old absolute window while it is used', function (): void {
    $token = customerNewToken(Customer::factory()->create());

    foreach ([30, 60, 90, 120] as $day) {
        $this->travelTo(now()->addDays(30));
        callMe($token)->assertOk();
    }

    expect($token->accessToken->fresh()->created_at->diffInDays(now(), true))->toBeGreaterThan(110);
});

it('refuses a customer token that sat unused for the idle window', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 200, 91);

    callMe($token)->assertUnauthorized();
});

it('accepts a customer token used just inside the idle window', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 200, 89);

    callMe($token)->assertOk();
});

it('counts a never-used token from its creation', function (): void {
    $stale = ageToken(customerNewToken(Customer::factory()->create()), 91);
    $fresh = ageToken(customerNewToken(Customer::factory()->create()), 89);

    callMe($stale)->assertUnauthorized();
    callMe($fresh)->assertOk();
});

it('caps even an active customer token at max_days', function (): void {
    config(['security.tokens.max_days' => 365]);

    $old = ageToken(customerNewToken(Customer::factory()->create()), 366, 1);
    $young = ageToken(customerNewToken(Customer::factory()->create()), 364, 1);

    callMe($old)->assertUnauthorized();
    callMe($young)->assertOk();
});

it('puts no cap on an active customer token while max_days is empty', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 2000, 1);

    callMe($token)->assertOk();
});

it('ends a staff token at staff_minutes from creation, however recently it was used', function (): void {
    $user = User::factory()->create();
    $expired = ageToken($user->createToken('staff'), 31, 0);
    $live = ageToken($user->createToken('staff'), 29, 29);

    forgetAuthGuards();
    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$expired->plainTextToken])->assertUnauthorized();

    forgetAuthGuards();
    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$live->plainTextToken])->assertOk();
});

it('does not apply max_days to staff tokens', function (): void {
    config(['security.tokens.max_days' => 10, 'security.tokens.staff_minutes' => 43200]);

    $token = ageToken(User::factory()->create()->createToken('staff'), 20, 1);

    forgetAuthGuards();
    getJson('/api/v1/user', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertOk();
});

it('turns idle expiry off at idle_days 0 and leaves the lifetime to sanctum.expiration', function (): void {
    config(['security.tokens.idle_days' => 0]);

    $idle = ageToken(customerNewToken(Customer::factory()->create()), 400, 399);
    callMe($idle)->assertOk();

    config(['sanctum.expiration' => 60 * 24 * 30]);

    callMe($idle)->assertUnauthorized();
});

it('still honours a token expires_at while idle expiry is on', function (): void {
    $token = customerNewToken(Customer::factory()->create());
    $token->accessToken->forceFill(['expires_at' => now()->subMinute()])->save();

    callMe($token)->assertUnauthorized();
});

it('gives a project model listed in idle_models the idle treatment', function (): void {
    $account = ServiceAccount::query()->create(['name' => 'integration']);
    $token = ageToken($account->createToken('integration'), 200, 1);

    expect(TokenLifetime::isValid($token->accessToken->fresh(), true))->toBeFalse();

    config(['security.tokens.idle_models' => [ServiceAccount::class]]);

    expect(TokenLifetime::isValid($token->accessToken->fresh(), true))->toBeTrue();

    $token->accessToken->forceFill(['last_used_at' => now()->subDays(91)])->save();

    expect(TokenLifetime::isValid($token->accessToken->fresh(), true))->toBeFalse();
});

it('never revives a token Sanctum already judged invalid', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 1, 0);

    expect(TokenLifetime::isValid($token->accessToken->fresh(), false))->toBeFalse();
});

it('leaves session authentication untouched', function (): void {
    config(['security.tokens.idle_days' => 1, 'security.tokens.staff_minutes' => 1]);

    $this->actingAs(User::factory()->create());
    $this->travelTo(now()->addYear());

    getJson('/api/v1/user')->assertOk();
});

it('prunes only the tokens past their own lifetime', function (): void {
    $customer = Customer::factory()->create();
    $user = User::factory()->create();

    $idleDead = ageToken(customerNewToken($customer), 200, 91);
    $idleLive = ageToken(customerNewToken($customer), 200, 5);
    $neverUsedDead = ageToken(customerNewToken($customer), 91);
    $staffDead = ageToken($user->createToken('staff'), 32, 0);
    $staffSlack = ageToken($user->createToken('staff'), 30, 0);
    $staffLive = ageToken($user->createToken('staff'), 5, 0);

    $this->artisan('tokens:prune')->assertSuccessful();

    $alive = PersonalAccessToken::query()->pluck('id')->all();

    expect($alive)->toEqualCanonicalizing([
        $idleLive->accessToken->id,
        $staffSlack->accessToken->id,
        $staffLive->accessToken->id,
    ])->and($alive)->not->toContain($idleDead->accessToken->id, $neverUsedDead->accessToken->id, $staffDead->accessToken->id);
});

it('prunes nothing for idle models while idle expiry is off', function (): void {
    config(['security.tokens.idle_days' => 0]);

    $token = ageToken(customerNewToken(Customer::factory()->create()), 400, 399);

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->whereKey($token->accessToken->id)->exists())->toBeTrue();
});

it('schedules tokens:prune in place of sanctum:prune-expired', function (): void {
    $commands = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->map(fn ($event): string => $event->command ?? '');

    expect($commands->contains(fn (string $c): bool => str_contains($c, 'tokens:prune')))->toBeTrue()
        ->and($commands->contains(fn (string $c): bool => str_contains($c, 'sanctum:prune-expired')))->toBeFalse();
});

it('prunes a customer token past max_days however recently it was used', function (): void {
    config(['security.tokens.max_days' => 365]);

    $customer = Customer::factory()->create();
    $old = ageToken(customerNewToken($customer), 366, 1);
    $young = ageToken(customerNewToken($customer), 364, 1);

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$young->accessToken->id]);
});

it('prunes the idle tokens of a project model listed in idle_models', function (): void {
    config(['security.tokens.idle_models' => [ServiceAccount::class]]);

    $account = ServiceAccount::query()->create(['name' => 'integration']);
    $idle = ageToken($account->createToken('integration'), 200, 91);
    $live = ageToken($account->createToken('integration'), 200, 5);

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$live->accessToken->id]);
});

it('prunes a token whose expires_at passed more than a day ago', function (): void {
    $customer = Customer::factory()->create();
    $dead = customerNewToken($customer);
    $dead->accessToken->forceFill(['expires_at' => now()->subDay()->subMinute()])->save();
    $slack = customerNewToken($customer);
    $slack->accessToken->forceFill(['expires_at' => now()->subHours(23)])->save();

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$slack->accessToken->id]);
});

it('prunes tokens past sanctum.expiration plus a day when it is set', function (): void {
    config(['sanctum.expiration' => 60 * 24 * 10]);

    $customer = Customer::factory()->create();
    $dead = ageToken(customerNewToken($customer), 12, 1);
    $live = ageToken(customerNewToken($customer), 10, 1);

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->pluck('id')->all())->toBe([$live->accessToken->id]);
});

it('refuses a staff token and a customer token that have no created_at', function (): void {
    $staff = User::factory()->create()->createToken('staff');
    $customer = customerNewToken(Customer::factory()->create());

    foreach ([$staff, $customer] as $token) {
        $token->accessToken->forceFill(['created_at' => null])->save();

        expect(TokenLifetime::isValid($token->accessToken->fresh(), true))->toBeFalse();
    }
});

it('names the config key and class when an idle model does not exist', function (): void {
    config(['security.tokens.idle_models' => ['App\\Models\\Missing']]);

    $token = customerNewToken(Customer::factory()->create());

    expect(fn (): bool => TokenLifetime::isValid($token->accessToken->fresh(), true))
        ->toThrow(LogicException::class, 'security.tokens.idle_models');
});

it('reads token lifetime settings from the environment, falling back on a blank or non-numeric value', function (array $env, array $expected): void {
    $keys = ['TOKEN_IDLE_DAYS', 'TOKEN_MAX_DAYS', 'STAFF_TOKEN_MINUTES'];
    $previous = array_map(getenv(...), $keys);

    try {
        foreach ($keys as $key) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }

        foreach ($env as $key => $value) {
            $_SERVER[$key] = $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }

        expect((require config_path('security.php'))['tokens'])->toMatchArray($expected);
    } finally {
        foreach (array_combine($keys, $previous) as $key => $value) {
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);

            if ($value !== false) {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }
    }
})->with([
    'nothing set' => [[], ['idle_days' => 90, 'max_days' => 365, 'staff_minutes' => 43200]],
    'all blank' => [['TOKEN_IDLE_DAYS' => '', 'TOKEN_MAX_DAYS' => '', 'STAFF_TOKEN_MINUTES' => ''], ['idle_days' => 90, 'max_days' => 365, 'staff_minutes' => 43200]],
    'non-numeric' => [['TOKEN_IDLE_DAYS' => 'soon', 'TOKEN_MAX_DAYS' => 'never', 'STAFF_TOKEN_MINUTES' => 'long'], ['idle_days' => 90, 'max_days' => 365, 'staff_minutes' => 43200]],
    'zero' => [['TOKEN_IDLE_DAYS' => '0', 'TOKEN_MAX_DAYS' => '0', 'STAFF_TOKEN_MINUTES' => '0'], ['idle_days' => 0, 'max_days' => null, 'staff_minutes' => 43200]],
    'numbers' => [['TOKEN_IDLE_DAYS' => '30', 'TOKEN_MAX_DAYS' => '100', 'STAFF_TOKEN_MINUTES' => '60'], ['idle_days' => 30, 'max_days' => 100, 'staff_minutes' => 60]],
]);

it('answers a stale customer token with the coded 401 and does not touch last_used_at', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 200, 91);
    $before = $token->accessToken->fresh()->last_used_at->toDateTimeString();

    callMe($token)
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');

    expect($token->accessToken->fresh()->last_used_at->toDateTimeString())->toBe($before);
});

it('refreshes last_used_at on a live customer token', function (): void {
    $token = ageToken(customerNewToken(Customer::factory()->create()), 200, 5);

    callMe($token)->assertOk();

    expect($token->accessToken->fresh()->last_used_at->isToday())->toBeTrue();
});

it('never prunes a token that isValid accepts, whatever its kind or age', function (int $idleDays, ?int $maxDays, ?int $sanctumMinutes): void {
    config([
        'security.tokens.idle_days' => $idleDays,
        'security.tokens.max_days' => $maxDays,
        'security.tokens.staff_minutes' => 43200,
        'sanctum.expiration' => $sanctumMinutes,
    ]);

    $customer = Customer::factory()->create();
    $user = User::factory()->create();
    $account = ServiceAccount::query()->create(['name' => 'integration']);
    config(['security.tokens.idle_models' => [Customer::class, ServiceAccount::class]]);

    $ages = [0, 1, 5, 29, 30, 31, 32, 88, 89, 90, 91, 92, 120, 363, 364, 365, 366, 367, 400];
    $tokens = [];

    foreach ($ages as $created) {
        foreach ([null, 0, 1, 89, 90, 91] as $used) {
            if ($used !== null && $used > $created) {
                continue;
            }

            foreach ([$customer, $account, $user] as $owner) {
                $tokens[] = ageToken($owner->createToken('t'), $created, $used)->accessToken;
            }
        }
    }

    // sanctum.expiration is judged by Sanctum before the callback, so mirror it here.
    $sanctumAccepts = fn ($token): bool => $sanctumMinutes === null
        || $token->created_at->gt(now()->subMinutes($sanctumMinutes));

    $accepted = collect($tokens)
        ->filter(fn ($token): bool => TokenLifetime::isValid($token->fresh(), $sanctumAccepts($token)))
        ->pluck('id')
        ->all();

    expect($accepted)->not->toBeEmpty();

    $this->artisan('tokens:prune')->assertSuccessful();

    $remaining = PersonalAccessToken::query()->pluck('id')->all();

    expect(array_diff($accepted, $remaining))->toBe([]);
})->with([
    'idle 90, no cap' => [90, null, null],
    'idle 90, cap 365' => [90, 365, null],
    'idle off, cap 365' => [0, 365, null],
    'idle off, sanctum 10 days' => [0, null, 60 * 24 * 10],
    'idle 30, cap 100' => [30, 100, null],
]);

it('prunes every token that is invalid by more than the one day of slack', function (): void {
    config(['security.tokens.idle_days' => 90, 'security.tokens.max_days' => 365, 'security.tokens.staff_minutes' => 43200]);

    $customer = Customer::factory()->create();
    $user = User::factory()->create();

    $dead = [
        ageToken(customerNewToken($customer), 200, 92)->accessToken,
        ageToken(customerNewToken($customer), 92)->accessToken,
        ageToken(customerNewToken($customer), 367, 1)->accessToken,
        ageToken($user->createToken('s'), 32, 0)->accessToken,
    ];

    foreach ($dead as $token) {
        expect(TokenLifetime::isValid($token->fresh(), true))->toBeFalse();
    }

    $this->artisan('tokens:prune')->assertSuccessful();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

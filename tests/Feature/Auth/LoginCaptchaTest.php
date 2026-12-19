<?php

declare(strict_types=1);

use App\Contracts\CaptchaVerifier;
use App\Enums\FoundationPanel;
use App\Models\Customer;
use App\Models\User;
use App\Support\Captcha\TurnstileCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    config(['captcha.staff' => true, 'captcha.customer' => true, 'captcha.after_failures' => 3, 'captcha.driver' => 'fake']);
    app()->forgetInstance(CaptchaVerifier::class);
});

function staffAttempt(string $email, string $password = 'wrong-password', array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->from(route('login'))->post(route('login.store'), ['email' => $email, 'password' => $password, ...$extra]);
}

function customerAttempt(string $email, string $password = 'wrong-password', array $extra = []): Illuminate\Testing\TestResponse
{
    return postJson('/api/v1/customer/auth/login', ['email' => $email, 'password' => $password, 'device_name' => 'Pixel', ...$extra]);
}

function failStaff(string $email, int $times): void
{
    foreach (range(1, $times) as $ignored) {
        staffAttempt($email);
    }
}

it('asks for no CAPTCHA before the threshold', function (): void {
    $user = User::factory()->create();

    failStaff($user->email, 1);

    staffAttempt($user->email)->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('captcha');
});

it('says a CAPTCHA is now needed on the failure that reaches the threshold', function (): void {
    $user = User::factory()->create();

    failStaff($user->email, 2);

    staffAttempt($user->email)->assertSessionHasErrors(['email', 'captcha']);
});

it('requires an answer after the threshold, even for the right password', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'password')->assertSessionHasErrors('captcha');

    $this->assertGuest();
});

it('refuses a wrong or expired answer and tells a missing one apart', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'password')->assertSessionHasErrors(['captcha' => __('ui.captcha.required')]);
    staffAttempt($user->email, 'password', ['captcha_token' => 'nope'])->assertSessionHasErrors(['captcha' => __('ui.captcha.failed')]);
    staffAttempt($user->email, 'password', ['captcha_token' => 'expired'])->assertSessionHasErrors(['captcha' => __('ui.captcha.failed')]);

    $this->assertGuest();
});

it('does not count a refused answer as a failed sign-in', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);
    $key = Str::lower($user->email).'|127.0.0.1';

    foreach (range(1, 6) as $ignored) {
        staffAttempt($user->email, 'password', ['captcha_token' => 'nope'])->assertSessionHasErrors('captcha');
    }

    expect(RateLimiter::attempts($key))->toBe(3);

    staffAttempt($user->email, 'password', ['captcha_token' => 'pass']);
    $this->assertAuthenticated();
});

it('signs in with a passing answer and clears the requirement', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));
    failStaff($user->email, 3);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'captcha_token' => 'pass'])
        ->assertRedirect(route('admin.dashboard', absolute: false));
    $this->assertAuthenticated();
    auth()->logout();

    // The success cleared the counter, so a fresh failure asks for nothing.
    staffAttempt($user->email)->assertSessionDoesntHaveErrors('captcha');
});

it('still counts a wrong password behind a passing answer', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'wrong-password', ['captcha_token' => 'pass'])->assertSessionHasErrors(['email', 'captcha']);

    $this->assertGuest();
});

it('locks out at the usual limit even with a passing answer', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        staffAttempt($user->email, 'wrong-password', ['captcha_token' => 'pass']);
    }

    staffAttempt($user->email, 'password', ['captcha_token' => 'pass'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many');
});

it('answers an unknown email, a disabled account and a real one alike', function (): void {
    $emails = [User::factory()->create()->email, User::factory()->inactive()->create()->email, 'ghost@example.com'];

    foreach ($emails as $email) {
        failStaff($email, 3);

        staffAttempt($email, 'password')
            ->assertSessionHasErrors(['captcha' => __('ui.captcha.required')])
            ->assertSessionDoesntHaveErrors('email');
        staffAttempt($email, 'wrong-password', ['captcha_token' => 'pass'])
            ->assertSessionHasErrors(['email' => __('auth.failed'), 'captcha' => __('ui.captcha.required')]);
    }
});

it('does not ask when the staff switch is off', function (): void {
    config(['captcha.staff' => false]);
    $user = User::factory()->create();
    failStaff($user->email, 4);

    staffAttempt($user->email)->assertSessionDoesntHaveErrors('captcha');
});

it('does not ask when the driver is none', function (): void {
    config(['captcha.driver' => 'none']);
    app()->forgetInstance(CaptchaVerifier::class);
    $user = User::factory()->create();
    failStaff($user->email, 4);

    staffAttempt($user->email)->assertSessionDoesntHaveErrors('captcha');
});

it('gives the login page the widget settings, or nothing when off', function (): void {
    config(['captcha.site_key' => 'site-key']);

    $this->get(route('login'))->assertInertia(fn ($page) => $page
        ->where('captcha.driver', 'fake')
        ->where('captcha.site_key', 'site-key')
        ->where('captcha.action', 'staff_login'));

    config(['captcha.staff' => false]);

    $this->get(route('login'))->assertInertia(fn ($page) => $page->where('captcha', null));
});

it('asks Turnstile for the staff login action', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => []]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true, 'action' => 'customer_login'])]);
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('captcha');

    expect(app(CaptchaVerifier::class))->toBeInstanceOf(TurnstileCaptcha::class);
    $this->assertGuest();
});

it('fails closed when Turnstile is unreachable', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's']);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::response('down', 503)]);
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('captcha');
    $this->assertGuest();
});

it('asks Turnstile again for every attempt, so a replayed token fails', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => []]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::sequence()
        ->push(['success' => true, 'action' => 'staff_login'])
        ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])]);
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'wrong-password', ['captcha_token' => 'tok'])->assertSessionHasErrors('email');
    staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors(['captcha' => __('ui.captcha.failed')]);

    Http::assertSentCount(2);
    $this->assertGuest();
});

it('hides the token and the answer from Telescope', function (): void {
    expect(config('telescope.hidden.parameters'))->toContain('captcha_token', 'captcha_key');
});

// Customer API

it('asks the API client for no CAPTCHA before the threshold', function (): void {
    $customer = Customer::factory()->create();

    foreach (range(1, 2) as $ignored) {
        customerAttempt($customer->email)->assertUnprocessable()->assertJsonPath('code', 'validation_failed');
    }
});

it('answers the failure that reaches the threshold with the coded captcha_required', function (): void {
    config(['captcha.site_key' => 'site-key']);
    $customer = Customer::factory()->create();

    foreach (range(1, 2) as $ignored) {
        customerAttempt($customer->email);
    }

    customerAttempt($customer->email)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'captcha_required')
        ->assertJsonPath('meta.reason', 'missing')
        ->assertJsonPath('meta.site_key', 'site-key')
        ->assertJsonPath('meta.action', 'customer_login')
        ->assertJsonPath('meta.driver', 'fake');
});

it('answers the API with the coded 422 and what a client needs to solve it', function (): void {
    config(['captcha.site_key' => 'site-key']);
    $customer = Customer::factory()->create();
    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email);
    }

    customerAttempt($customer->email, 'password')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'captcha_required')
        ->assertJsonPath('meta.reason', 'missing')
        ->assertJsonPath('meta.site_key', 'site-key')
        ->assertJsonPath('meta.action', 'customer_login')
        ->assertJsonPath('meta.driver', 'fake')
        ->assertJsonStructure(['message', 'code', 'meta', 'request_id']);

    expect($customer->tokens()->count())->toBe(0);
});

it('reports a wrong answer on the API and does not add a failure', function (): void {
    $customer = Customer::factory()->create();
    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email);
    }

    foreach (range(1, 4) as $ignored) {
        customerAttempt($customer->email, 'password', ['captcha_token' => 'nope'])
            ->assertJsonPath('code', 'captcha_required')
            ->assertJsonPath('meta.reason', 'wrong');
    }

    customerAttempt($customer->email, 'password', ['captcha_token' => 'pass'])->assertOk();
});

it('signs the customer in with a passing answer and clears the requirement', function (): void {
    $customer = Customer::factory()->create();
    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email);
    }

    customerAttempt($customer->email, 'password', ['captcha_token' => 'pass'])->assertOk();
    customerAttempt($customer->email)->assertJsonPath('code', 'validation_failed');
    customerAttempt($customer->email)->assertJsonPath('code', 'validation_failed');
});

it('answers the API alike for an unknown email and a real one', function (): void {
    $customer = Customer::factory()->create();
    $answers = [];

    foreach ([$customer->email, 'ghost@example.com'] as $email) {
        foreach (range(1, 3) as $ignored) {
            customerAttempt($email);
        }
        $answers[] = customerAttempt($email, 'password')->json();
    }

    unset($answers[0]['request_id'], $answers[1]['request_id']);
    expect($answers[0])->toBe($answers[1]);
});

it('does not ask the API when the customer switch is off', function (): void {
    config(['captcha.customer' => false]);
    $customer = Customer::factory()->create();

    foreach (range(1, 4) as $ignored) {
        customerAttempt($customer->email)->assertJsonPath('code', 'validation_failed');
    }
});

it('keeps the staff and customer requirements apart', function (): void {
    $customer = Customer::factory()->create(['email' => 'same@example.com']);
    $user = User::factory()->create(['email' => 'same@example.com']);
    failStaff($user->email, 3);

    customerAttempt($customer->email, 'password')->assertOk();
});

it('refuses a token solved for the other population', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => []]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::response(['success' => true, 'action' => 'staff_login'])]);
    $customer = Customer::factory()->create();
    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email);
    }

    customerAttempt($customer->email, 'password', ['captcha_token' => 'tok'])->assertJsonPath('code', 'captcha_required');
});

// Long window, per-IP trigger, in-flight counting, route throttle, refusal budget

it('asks for a CAPTCHA after slow guessing that never trips the one-minute lockout', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 3) as $ignored) {
        staffAttempt($user->email);
        $this->travel(61)->seconds();
    }

    expect(RateLimiter::attempts(Str::lower($user->email).'|127.0.0.1'))->toBe(0);
    staffAttempt($user->email, 'password')->assertSessionHasErrors(['captcha' => __('ui.captcha.required')]);
    $this->assertGuest();
});

it('forgets the failures once the CAPTCHA window has passed', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);

    $this->travel(config('captcha.window_minutes') + 1)->minutes();

    staffAttempt($user->email)->assertSessionDoesntHaveErrors('captcha');
});

it('asks for a CAPTCHA once one address has failed against many emails', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 10) as $number) {
        staffAttempt("ghost{$number}@example.com");
    }

    staffAttempt($user->email, 'password')->assertSessionHasErrors(['captcha' => __('ui.captcha.required')]);
    $this->assertGuest();
});

it('asks for the same on the API after a spray across emails', function (): void {
    // The route's own 10 a minute would stop a longer spray before this one counted.
    config(['captcha.ip_after_failures' => 5]);
    $customer = Customer::factory()->create();

    foreach (range(1, 5) as $number) {
        customerAttempt("ghost{$number}@example.com");
    }

    customerAttempt($customer->email, 'password')->assertJsonPath('code', 'captcha_required');
});

it('does not let a successful sign-in wipe the per-IP failures', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    foreach (range(1, 10) as $number) {
        staffAttempt("ghost{$number}@example.com");
    }

    staffAttempt($user->email, 'password', ['captcha_token' => 'pass']);
    $this->assertAuthenticated();
    auth()->logout();

    staffAttempt($user->email, 'password')->assertSessionHasErrors('captcha');
});

it('counts the attempt before it looks at the credentials', function (): void {
    $user = User::factory()->create();
    $seen = [];
    $key = Str::lower($user->email).'|127.0.0.1';

    User::retrieved(function () use (&$seen, $key): void {
        $seen[] = [RateLimiter::attempts($key), RateLimiter::attempts('captcha|'.$key)];
    });

    staffAttempt($user->email);

    expect($seen[0])->toBe([1, 1]);
});

it('counts attempts that are still in flight toward the lockout and the CAPTCHA', function (): void {
    $user = User::factory()->create();
    $key = Str::lower($user->email).'|127.0.0.1';

    // Three parallel attempts that have reserved a slot but not yet failed.
    RateLimiter::increment('captcha|'.$key, 1800, 3);

    staffAttempt($user->email, 'password')->assertSessionHasErrors('captcha');

    RateLimiter::increment($key, 60, 5);

    staffAttempt($user->email, 'password', ['captcha_token' => 'pass'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many');
    $this->assertGuest();
});

it('does not let a refused CAPTCHA keep a slot', function (): void {
    $user = User::factory()->create();
    failStaff($user->email, 3);
    $key = Str::lower($user->email).'|127.0.0.1';

    staffAttempt($user->email, 'password', ['captcha_token' => 'nope']);

    expect(RateLimiter::attempts($key))->toBe(3)
        ->and(RateLimiter::attempts('captcha|'.$key))->toBe(3)
        ->and(RateLimiter::attempts('ip|127.0.0.1'))->toBe(3);
});

it('gives a successful sign-in back its slot on the per-IP counters', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin', FoundationPanel::Admin, true));

    staffAttempt($user->email, 'password');

    expect(RateLimiter::attempts('ip|127.0.0.1'))->toBe(0)
        ->and(RateLimiter::attempts('captcha-ip|127.0.0.1'))->toBe(0);
});

it('throttles the staff login route by address before any CAPTCHA call', function (): void {
    $route = app('router')->getRoutes()->getByName('login.store');
    $limit = RateLimiter::limiter('login')(Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '2001:db8:1:2:aaaa::1']));
    $same = RateLimiter::limiter('login')(Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '2001:db8:1:2:bbbb::9']));

    expect($route->gatherMiddleware())->toContain('throttle:login')
        ->and($limit->key)->toBe($same->key)
        ->and($limit->maxAttempts)->toBe(20);
});

it('answers 429 to the staff login route past the per-address ceiling', function (): void {
    foreach (range(1, 20) as $number) {
        post(route('login.store'), ['email' => "ghost{$number}@example.com", 'password' => 'x', 'captcha_token' => 'pass'])
            ->assertStatus(302);
    }

    post(route('login.store'), ['email' => 'ghost@example.com', 'password' => 'x'])->assertStatus(429);
});

it('stops calling the provider once an address has too many refused answers, without touching the lockout', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => [], 'captcha.refusal_limit' => 4]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::response(['success' => false])]);
    $user = User::factory()->create();
    failStaff($user->email, 3);
    $key = Str::lower($user->email).'|127.0.0.1';

    foreach (range(1, 4) as $ignored) {
        staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('captcha');
    }

    staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('email');

    Http::assertSentCount(4);
    expect(RateLimiter::attempts($key))->toBe(3);
    $this->assertGuest();
});

it('does not count a missing answer as a refusal', function (): void {
    config(['captcha.refusal_limit' => 2]);
    $user = User::factory()->create();
    failStaff($user->email, 3);

    foreach (range(1, 5) as $ignored) {
        staffAttempt($user->email, 'password')->assertSessionHasErrors(['captcha' => __('ui.captcha.required')]);
    }
});

it('defaults the driver to none so a public staging site accepts no known answer', function (): void {
    expect((require config_path('captcha.php'))['driver'])->toBe('none');
});

it('hides the secret and the provider response from Telescope', function (): void {
    expect(config('telescope.hidden.parameters'))->toContain('secret', 'response');
});

it('answers an unknown email, a wrong password and a disabled account identically at every attempt count', function (): void {
    $real = User::factory()->create();
    $disabled = User::factory()->inactive()->create();
    $sequences = [];

    foreach (['wrong' => $real->email, 'disabled' => $disabled->email, 'unknown' => 'ghost@example.com'] as $label => $email) {
        RateLimiter::clear(Str::lower($email).'|127.0.0.1');
        RateLimiter::clear('captcha|'.Str::lower($email).'|127.0.0.1');
        RateLimiter::clear('ip|127.0.0.1');
        RateLimiter::clear('captcha-ip|127.0.0.1');

        foreach (range(1, 4) as $attempt) {
            $response = staffAttempt($email, $label === 'disabled' ? 'password' : 'wrong-password');
            $sequences[$label][$attempt] = [$response->status(), $response->headers->get('Location'), session('errors')['default']['messages'] ?? null];
        }
    }

    expect($sequences['disabled'])->toBe($sequences['wrong'])
        ->and($sequences['unknown'])->toBe($sequences['wrong'])
        ->and($sequences['wrong'][2][2])->not->toHaveKey('captcha')
        ->and($sequences['wrong'][3][2])->toHaveKey('captcha');
});

it('asks for a CAPTCHA on exactly the eleventh attempt of a spray across different emails, not the tenth', function (): void {
    foreach (range(1, 9) as $number) {
        staffAttempt("spray{$number}@example.com")->assertSessionDoesntHaveErrors('captcha');
    }

    // The tenth is still answered without a check; its failure tells the client the next one needs it.
    staffAttempt('spray10@example.com')->assertSessionHasErrors(['email' => __('auth.failed'), 'captcha' => __('ui.captcha.required')]);
    staffAttempt('spray11@example.com')->assertSessionHasErrors(['captcha' => __('ui.captcha.required')])->assertSessionDoesntHaveErrors('email');
});

it('ships the refusal budget of ten wrong answers per five minutes and the 3 and 10 failure thresholds', function (): void {
    $defaults = require config_path('captcha.php');

    expect($defaults['refusal_limit'])->toBe(10)
        ->and($defaults['refusal_window_seconds'])->toBe(300)
        ->and($defaults['after_failures'])->toBe(3)
        ->and($defaults['ip_after_failures'])->toBe(10)
        ->and($defaults['window_minutes'])->toBe(30);
});

it('stops calling the provider for the API login once the refusal budget is spent', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => [], 'captcha.refusal_limit' => 3]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::response(['success' => false])]);
    $customer = Customer::factory()->create();
    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email);
    }

    foreach (range(1, 3) as $ignored) {
        customerAttempt($customer->email, 'password', ['captcha_token' => 'tok'])->assertJsonPath('code', 'captcha_required');
    }

    customerAttempt($customer->email, 'password', ['captcha_token' => 'tok'])->assertUnprocessable();

    Http::assertSentCount(3);
});

it('treats a Turnstile timeout and a malformed answer as a refused CAPTCHA on login', function (mixed $fake): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => []]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => $fake]);
    $user = User::factory()->create();
    failStaff($user->email, 3);

    staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('captcha');
    $this->assertGuest();
})->with([
    'timeout' => fn (): Closure => fn (): never => throw new Illuminate\Http\Client\ConnectionException('cURL error 28: timed out'),
    'malformed json' => fn () => Http::response('{not json'),
]);

it('counts failed staff sign-ins per IPv6 /64, so rotating addresses inside it does not reset the CAPTCHA', function (): void {
    $user = User::factory()->create();

    foreach (['2001:db8:1:2::1', '2001:db8:1:2:aaaa::2', '2001:db8:1:2:bbbb::3'] as $address) {
        test()->withServerVariables(['REMOTE_ADDR' => $address]);
        staffAttempt($user->email);
    }

    expect(RateLimiter::attempts('captcha-ip|2001:db8:1:2::/64'))->toBe(3)
        ->and(RateLimiter::attempts('captcha|'.Str::lower($user->email).'|2001:db8:1:2::/64'))->toBe(3);

    test()->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:cccc::4']);
    staffAttempt($user->email, 'password')->assertSessionHasErrors('captcha');
});

it('keeps a different IPv6 /64 on its own counter', function (): void {
    $user = User::factory()->create();

    foreach (['2001:db8:1:2::1', '2001:db8:1:3::1'] as $address) {
        test()->withServerVariables(['REMOTE_ADDR' => $address]);
        staffAttempt($user->email);
    }

    expect(RateLimiter::attempts('captcha-ip|2001:db8:1:2::/64'))->toBe(1)
        ->and(RateLimiter::attempts('captcha-ip|2001:db8:1:3::/64'))->toBe(1);
});

it('keys the rate limiters by the full IPv4 address and by the /64 for IPv6', function (): void {
    $key = fn (string $address): string => RateLimiter::limiter('password-reset')(Request::create('/x', 'POST', server: ['REMOTE_ADDR' => $address]))->key;

    expect($key('203.0.113.7'))->not->toBe($key('203.0.113.8'))
        ->and($key('2001:db8:1:2:aaaa::1'))->toBe($key('2001:db8:1:2:bbbb::9'))
        ->and($key('2001:db8:1:2::1'))->not->toBe($key('2001:db8:1:3::1'));
});

it('keys an IPv4-mapped IPv6 address as the IPv4 it wraps and leaves plain IPv4 whole', function (): void {
    expect(App\Support\Captcha\ClientAddress::key('::ffff:1.2.3.4'))->toBe('1.2.3.4')
        ->and(App\Support\Captcha\ClientAddress::key('1.2.3.4'))->toBe('1.2.3.4')
        ->and(App\Support\Captcha\ClientAddress::key('1.2.3.5'))->toBe('1.2.3.5')
        ->and(App\Support\Captcha\ClientAddress::key('2001:db8:1:2:aaaa::1'))->toBe('2001:db8:1:2::/64');

    $user = User::factory()->create();
    test()->withServerVariables(['REMOTE_ADDR' => '::ffff:1.2.3.4']);
    staffAttempt($user->email);

    expect(RateLimiter::attempts('captcha-ip|1.2.3.4'))->toBe(1);
});

it('shares the sign-in lockout counters across one IPv6 /64 but not across different ones', function (): void {
    config(['captcha.staff' => false]);
    $email = 'someone@example.com';

    foreach (range(1, 5) as $n) {
        test()->withServerVariables(['REMOTE_ADDR' => "2001:db8:1:2:{$n}::{$n}"]);
        staffAttempt($email);
    }

    expect(RateLimiter::attempts("{$email}|2001:db8:1:2::/64"))->toBe(5)
        ->and(RateLimiter::attempts('ip|2001:db8:1:2::/64'))->toBe(5);

    test()->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2:ffff::9']);
    staffAttempt($email)->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many login attempts');

    test()->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:3::1']);
    staffAttempt($email)->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->not->toContain('Too many login attempts')
        ->and(RateLimiter::attempts("{$email}|2001:db8:1:3::/64"))->toBe(1);
});

it('shares the refused-CAPTCHA budget across one IPv6 /64 but not across different ones', function (): void {
    config(['captcha.driver' => 'turnstile', 'captcha.secret' => 's', 'captcha.hostnames' => [], 'captcha.refusal_limit' => 3, 'captcha.after_failures' => 0, 'captcha.ip_after_failures' => 0]);
    app()->forgetInstance(CaptchaVerifier::class);
    Http::fake(['*' => Http::response(['success' => false])]);
    $user = User::factory()->create();

    foreach (range(1, 3) as $n) {
        test()->withServerVariables(['REMOTE_ADDR' => "2001:db8:5:6:{$n}::{$n}"]);
        staffAttempt($user->email, 'password', ['captcha_token' => 'tok'])->assertSessionHasErrors('captcha');
    }

    expect(RateLimiter::attempts('captcha-refused|2001:db8:5:6::/64'))->toBe(3);

    test()->withServerVariables(['REMOTE_ADDR' => '2001:db8:5:6:9::9']);
    staffAttempt($user->email, 'password', ['captcha_token' => 'tok']);
    Http::assertSentCount(3);

    test()->withServerVariables(['REMOTE_ADDR' => '2001:db8:5:7::1']);
    staffAttempt($user->email, 'password', ['captcha_token' => 'tok']);
    Http::assertSentCount(4);
});

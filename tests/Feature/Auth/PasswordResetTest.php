<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use App\Notifications\StaffResetPassword;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => config(['security.staff_password_reset' => true]));

test('the forgot password page can be rendered', function (): void {
    $this->get(route('password.request'))->assertOk();
});

test('a reset link is emailed to a registered user', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($user, StaffResetPassword::class);
});

test('an unregistered email is answered identically and sends nothing', function (): void {
    Notification::fake();

    $response = $this->post(route('password.email'), ['email' => 'nobody@example.com']);

    $response->assertSessionHasNoErrors();
    // Same status message as the registered-user case, so the endpoint cannot
    // be used to discover which addresses have accounts.
    expect($response->getSession()->get('status'))
        ->toBe('If that email address is registered, a password reset link is on its way.');

    Notification::assertNothingSent();
});

test('an admin panel user is answered identically but is sent no reset link', function (): void {
    Notification::fake();

    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole('editor', FoundationPanel::Admin, false, 1));

    $response = $this->post(route('password.email'), ['email' => $admin->email]);

    $response->assertSessionHasNoErrors();
    // Same status as every other case, so blocked accounts stay indistinguishable.
    expect($response->getSession()->get('status'))
        ->toBe('If that email address is registered, a password reset link is on its way.');

    Notification::assertNothingSent();
});

test('the reset password page can be rendered from the emailed link', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, StaffResetPassword::class, function (StaffResetPassword $notification) use ($user): true {
        $this->get(route('password.reset', $notification->plainToken()).'?email='.urlencode($user->email))
            ->assertOk();

        return true;
    });
});

test('a password can be reset with a valid token', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, StaffResetPassword::class, function (StaffResetPassword $notification) use ($user): true {
        $response = $this->post(route('password.store'), [
            'token' => $notification->plainToken(),
            'email' => $user->email,
            'password' => 'new-Password1!',
            'password_confirmation' => 'new-Password1!',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect(route('login'));

        expect(Hash::check('new-Password1!', $user->refresh()->password))->toBeTrue();

        return true;
    });
});

test('a password cannot be reset with an invalid token', function (): void {
    $user = User::factory()->create();
    $original = $user->password;

    $this->post(route('password.store'), [
        'token' => 'not-a-real-token',
        'email' => $user->email,
        'password' => 'new-Password1!',
        'password_confirmation' => 'new-Password1!',
    ])->assertSessionHasErrors('email');

    expect($user->refresh()->password)->toBe($original);
});

test('an unknown email is answered exactly like a bad token', function (): void {
    $user = User::factory()->create();

    $payload = fn (string $email): array => [
        'token' => 'not-a-real-token',
        'email' => $email,
        'password' => 'new-Password1!',
        'password_confirmation' => 'new-Password1!',
    ];

    $this->post(route('password.store'), $payload($user->email))->assertSessionHasErrors('email');
    $badToken = session('errors')->first('email');

    $this->post(route('password.store'), $payload('ghost@example.com'))->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toBe($badToken)
        ->and($badToken)->toBe(__('passwords.token'));
});

test('the reset is rejected when the confirmation does not match', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, StaffResetPassword::class, function (StaffResetPassword $notification) use ($user): true {
        $this->post(route('password.store'), [
            'token' => $notification->plainToken(),
            'email' => $user->email,
            'password' => 'new-Password1!',
            'password_confirmation' => 'a-different-Password1!',
        ])->assertSessionHasErrors('password');

        return true;
    });
});

test('the reset link request is throttled', function (): void {
    Notification::fake();

    $user = User::factory()->create();

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $this->post(route('password.email'), ['email' => $user->email]);
    }

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertStatus(429);
});

test('the password broker is backed by a real tokens table', function (): void {
    // Guards the migration this feature depends on.
    expect(Schema::hasTable('password_reset_tokens'))->toBeTrue()
        ->and(config('auth.passwords.users.table'))->toBe('password_reset_tokens');

    $user = User::factory()->create();
    $token = Password::broker()->createToken($user);

    expect(Password::broker()->tokenExists($user, $token))->toBeTrue();
});

describe('when staff self-service reset is switched off', function (): void {
    beforeEach(fn () => config(['security.staff_password_reset' => false]));

    test('every staff reset route answers 404 and sends nothing', function (): void {
        Notification::fake();

        $user = User::factory()->create();

        $this->get(route('password.request'))->assertNotFound();
        $this->post(route('password.email'), ['email' => $user->email])->assertNotFound();
        $this->get(route('password.reset', 'any-token'))->assertNotFound();
        $this->post(route('password.store'), [
            'token' => 'any-token',
            'email' => $user->email,
            'password' => 'new-Password1!',
            'password_confirmation' => 'new-Password1!',
        ])->assertNotFound();

        Notification::assertNothingSent();
    });

    test('a link already in an inbox stops working', function (): void {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->get(route('password.reset', $token).'?email='.urlencode($user->email))->assertNotFound();
    });

    test('the login page does not offer the link', function (string $path): void {
        $this->get($path)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('auth/login')
                ->where('canResetPassword', false));
    })->with(['/login', '/']);

    test('the customer reset page is not affected', function (): void {
        $this->get(route('customer.password.reset', 'any-token'))->assertOk();
    });
});

test('staff self-service reset is off by default', function (): void {
    expect((require config_path('security.php'))['staff_password_reset'])->toBeFalse();
});

test('the login page offers the link when switched on', function (string $path): void {
    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('auth/login')
            ->where('canResetPassword', true));
})->with(['/login', '/']);

test('the reset notification is queued and its payload holds a stash key, not the token', function (): void {
    Queue::fake();

    $token = 'plain-reset-token-123';
    User::factory()->create()->sendPasswordResetNotification($token);

    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->notification instanceof ShouldQueue
        && ! str_contains(serialize($job), $token)
        && $job->notification->plainToken() === $token);
});

test('the reset link is built from APP_URL whatever the request host is', function (): void {
    config(['app.url' => 'https://app.example.test']);

    $user = User::factory()->create();
    $notification = new StaffResetPassword('plain-reset-token-123');

    $this->withServerVariables(['HTTP_HOST' => 'evil.example'])->get('/');

    expect($notification->toMail($user)->actionUrl)
        ->toStartWith('https://app.example.test/reset-password/plain-reset-token-123?email=');
});

test('a reset notification whose token has left the stash sends no mail', function (): void {
    Mail::fake();

    $user = User::factory()->create();
    $notification = new StaffResetPassword('plain-reset-token-123');
    Cache::flush();

    expect(fn () => $user->notify($notification))->toThrow(RuntimeException::class);
    Mail::assertNothingSent();
});

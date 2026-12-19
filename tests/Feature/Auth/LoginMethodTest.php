<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\LoginMethod;
use App\Models\User;
use App\Notifications\StaffResetPassword;
use App\Support\Panels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Fixtures\Enums\LoginPanel;

function passwordAttempt(string $email, string $password = 'password'): Illuminate\Testing\TestResponse
{
    return test()->from(route('login'))->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

it('defaults every shipped panel to the password form at login', function (): void {
    expect(FoundationPanel::Admin->loginMethod())->toBe(LoginMethod::Password)
        ->and(FoundationPanel::Admin->loginRoute())->toBe('login');
});

it('refuses a code-only user at the password form like an unknown email', function (): void {
    $codeOnly = loginPanelUser(LoginPanel::CodeOnly);
    $wrong = passwordAttempt('ghost@example.com');
    $refused = passwordAttempt($codeOnly->email);

    expect($refused->status())->toBe($wrong->status())
        ->and($refused->headers->get('Location'))->toBe($wrong->headers->get('Location'));

    $refused->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

it('spends one hash check on a code-only user, a password-less user and an unknown email alike', function (string $kind): void {
    $email = match ($kind) {
        'code-only' => loginPanelUser(LoginPanel::CodeOnly)->email,
        'password-less' => loginPanelUser(LoginPanel::PasswordThenCode, ['password' => null])->email,
        'unknown' => 'ghost@example.com',
    };
    passwordAttempt('warm-up@example.com');

    Hash::spy();

    passwordAttempt($email, 'submitted-password');

    Hash::shouldHaveReceived('check')->withArgs(fn (string $value): bool => $value === 'submitted-password')->once();
})->with(['code-only', 'password-less', 'unknown']);

it('refuses a password-less user on a password panel with the same answer', function (): void {
    $user = User::factory()->create(['password' => null]);

    passwordAttempt($user->email, 'anything')->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
});

it('counts a refused code-only attempt toward the lockout', function (): void {
    $codeOnly = loginPanelUser(LoginPanel::CodeOnly);

    foreach (range(1, 6) as $ignored) {
        passwordAttempt($codeOnly->email);
    }

    passwordAttempt($codeOnly->email)->assertSessionHasErrors('email');

    expect(collect(app('session.store')->get('errors')->getBag('default')->get('email'))->first())->toContain('Too many login attempts');
});

it('still signs in a password user', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));

    passwordAttempt($user->email)->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);
});

it('sends no reset link to a code-only user and answers like for an unknown email', function (): void {
    config(['security.staff_password_reset' => true]);

    Notification::fake();
    $codeOnly = loginPanelUser(LoginPanel::CodeOnly);

    $refused = $this->post(route('password.email'), ['email' => $codeOnly->email]);
    $unknown = $this->post(route('password.email'), ['email' => 'ghost@example.com']);

    Notification::assertNothingSent();
    expect($refused->status())->toBe($unknown->status())
        ->and(session('status'))->toBe('If that email address is registered, a password reset link is on its way.');
});

it('sends a reset link to a password-then-code user', function (): void {
    config(['security.staff_password_reset' => true]);

    Notification::fake();
    $user = loginPanelUser(LoginPanel::PasswordThenCode);

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, StaffResetPassword::class);
});

it('creates a user without a password only on a code-only panel', function (): void {
    actingAsAdmin();
    Panels::registerForTests(...LoginPanel::cases());
    $role = makePanelRole('code-member', LoginPanel::CodeOnly, false, 1);

    $this->post(route('admin.users.store'), ['name' => 'Cody', 'email' => 'cody@example.com', 'role' => $role->name])
        ->assertSessionDoesntHaveErrors();

    $plain = makePanelRole('plain-member', FoundationPanel::Admin, false, 1);

    $this->post(route('admin.users.store'), ['name' => 'Pat', 'email' => 'pat@example.com', 'role' => $plain->name])
        ->assertSessionHasErrors('password');

    expect(User::query()->where('email', 'cody@example.com')->sole()->password)->toBeNull();
});

function queriesFor(string $email): array
{
    passwordAttempt('warm-up@example.com');
    DB::flushQueryLog();
    DB::enableQueryLog();

    passwordAttempt($email, 'wrong-password');

    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

it('runs the same queries for a known password user, a code-only user and an unknown email', function (): void {
    $known = User::factory()->create();
    $known->assignRole(makePanelRole('plain', FoundationPanel::Admin, false, 1));
    $codeOnly = loginPanelUser(LoginPanel::CodeOnly);

    $shapes = [
        'known' => queriesFor($known->email),
        'code-only' => queriesFor($codeOnly->email),
        'unknown' => queriesFor('ghost@example.com'),
    ];

    expect(implode(' ', $shapes['unknown']))->toContain('model_has_roles');
    expect(collect($shapes)->map(fn (array $queries): int => count($queries))->unique()->count())->toBe(1, json_encode($shapes));
});

it('requires a password to move a password-less user to a password panel', function (): void {
    actingAsAdmin();
    Panels::registerForTests(...LoginPanel::cases());
    $codeRole = makePanelRole('code-member', LoginPanel::CodeOnly, false, 1);
    $plainRole = makePanelRole('plain-member', FoundationPanel::Admin, false, 1);
    $user = User::factory()->create(['password' => null]);
    $user->assignRole($codeRole);

    $payload = ['name' => $user->name, 'email' => $user->email];

    $this->patch(route('admin.users.update', $user->uuid), [...$payload, 'role' => $plainRole->name])->assertSessionHasErrors('password');
    $this->patch(route('admin.users.update', $user->uuid), [...$payload, 'role' => $codeRole->name])->assertSessionDoesntHaveErrors();
    $this->patch(route('admin.users.update', $user->uuid), [...$payload, 'role' => $plainRole->name, 'password' => 'brand-New-password1'])->assertSessionDoesntHaveErrors();
});

it('registers test panels only while tests run', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    expect(fn () => Panels::registerForTests(...LoginPanel::cases()))->toThrow(LogicException::class);
});

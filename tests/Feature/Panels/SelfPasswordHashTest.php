<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

// AuthenticateSession compares the session's stamped password hash against the
// user's current one on every request. The admin users screen writes a password
// outside the guard, and `UserPolicy::update()` permits self-edit — so without
// re-pointing the guard at the saved instance, an admin changing their own
// password is signed out on their very next click, with no explanation.
//
// Asserted behaviourally: the stamp is an HMAC of the hash, so comparing it to
// the raw value directly would only ever test the comparison, not the outcome.

it('keeps an admin signed in through a real session after changing their own password', function (): void {
    $admin = User::factory()->create([
        'email' => 'self-editor@example.com',
        'password' => bcrypt('original-password'),
    ]);
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    // A genuine login, so the session carries a real stamp rather than one
    // actingAs() would refresh for us.
    $this->post(route('login.store'), [
        'email' => 'self-editor@example.com',
        'password' => 'original-password',
    ])->assertRedirect();

    expect(Auth::check())->toBeTrue();

    $this->put(route('admin.users.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'password' => 'Str0ng!Passw0rd#2026',
        'password_confirmation' => 'Str0ng!Passw0rd#2026',
        'role' => FoundationRole::Admin->value,
        'status' => 1,
    ])->assertRedirect();

    // The very next request must not bounce them to login.
    $this->get(route('admin.users.index'))->assertOk();
});

it('still signs out a session whose password was changed elsewhere', function (): void {
    $admin = User::factory()->create([
        'email' => 'victim@example.com',
        'password' => bcrypt('original-password'),
    ]);
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $this->post(route('login.store'), [
        'email' => 'victim@example.com',
        'password' => 'original-password',
    ])->assertRedirect();

    // AuthenticateSession early-returns on the login request itself (there is no
    // authenticated user yet when the middleware runs), so the stamp lands on the
    // FIRST request after login. One navigation is what a real session always
    // does before anything else can happen.
    $this->get(route('admin.users.index'))->assertOk();
    expect(session('password_hash_web'))->not->toBeNull();

    // Someone else rotates the password — this session must not survive.
    User::query()->find($admin->id)->forceFill(['password' => bcrypt('rotated-elsewhere')])->save();

    // The guard caches its resolved user for the life of the process, so without
    // this the next request would compare the stamp against the STALE instance
    // and pass. A real browser gets a fresh process and re-reads from the
    // database, which is what this reproduces.
    $this->app['auth']->forgetGuards();

    $this->get(route('admin.users.index'))->assertRedirect(route('login'));
});

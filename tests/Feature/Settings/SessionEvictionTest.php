<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;

// Changing a password is what someone does when they believe a session was
// stolen. `Auth::logoutOtherDevices()` only re-hashes and fires an event — the
// eviction lives in AuthenticateSession, so without that middleware registered
// this whole guarantee was inert while still being announced to the user.

it('registers the middleware that makes session eviction work', function (): void {
    $kernel = app(Illuminate\Contracts\Http\Kernel::class);
    $property = new ReflectionClass($kernel)->getProperty('middlewareGroups');

    expect($property->getValue($kernel)['web'])
        ->toContain(Illuminate\Session\Middleware\AuthenticateSession::class);
});

it('invalidates a session whose stored password hash no longer matches', function (): void {
    $user = User::factory()->create(['password' => bcrypt('original-password')]);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();

    // Another session changes the password.
    $user->forceFill(['password' => bcrypt('rotated-password')])->save();

    // The stale session is evicted on its very next request.
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

it('rotates the remember token on a password change', function (): void {
    $user = User::factory()->create(['password' => bcrypt('original-password')]);
    $user->forceFill(['remember_token' => 'stolen-token'])->save();

    $this->actingAs($user)->put(route('password.update'), [
        'current_password' => 'original-password',
        'password' => 'Str0ng!Passw0rd#2026',
        'password_confirmation' => 'Str0ng!Passw0rd#2026',
    ])->assertRedirect();

    // A stolen remember-me cookie must not survive the change.
    expect($user->fresh()->remember_token)->not->toBe('stolen-token');
});

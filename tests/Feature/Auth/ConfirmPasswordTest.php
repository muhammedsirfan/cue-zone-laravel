<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Http\Middleware\RequirePasswordForInertia;
use App\Models\Role;
use App\Models\User;

use function Pest\Laravel\actingAs;

/**
 * The `password.confirm` step-up on the sensitive routes. Every other feature
 * test runs with the confirmation pre-stamped (see tests/Pest.php); these clear
 * it so the middleware actually engages.
 */
beforeEach(function (): void {
    forgetPasswordConfirmation();
});

it('redirects to the confirm-password screen before impersonating', function (): void {
    actingAsAdmin();

    $target = User::factory()->create();
    $target->assignRole(makePanelRole('cashier', FoundationPanel::Admin, false, 10));

    $this->post(route('impersonate.start', $target))
        ->assertRedirect(route('password.confirm'));

    expect(session()->has('impersonated_by'))->toBeFalse();
});

it('guards role and user writes but not reads', function (): void {
    actingAsAdmin();

    $this->get(route('admin.roles.index'))->assertOk();

    $this->post(route('admin.roles.store'), ['name' => 'Nope', 'level' => 10, 'permissions' => []])
        ->assertRedirect(route('password.confirm'));
});

it('guards the backup download', function (): void {
    actingAsAdmin();

    $this->get(route('backups.download'))->assertRedirect(route('password.confirm'));
});

it('lets the request through once the password is confirmed', function (): void {
    $admin = actingAsAdmin();

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    $this->post(route('admin.roles.store'), [
        'name' => 'Supervisor',
        'level' => 10,
        'permissions' => [],
    ])->assertRedirect(route('admin.roles.index'));
});

it('rejects a wrong password and stays unconfirmed', function (): void {
    actingAsAdmin();

    $this->post(route('password.confirm.store'), ['password' => 'not-the-password'])
        ->assertSessionHasErrors('password');

    $this->get(route('backups.download'))->assertRedirect(route('password.confirm'));
});

it('never blocks leaving an impersonation session', function (): void {
    // An impersonated user may hold no permissions at all, so the exit route
    // must stay reachable without a step-up.
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('cashier', FoundationPanel::Admin, false, 10));
    actingAs($user);

    $this->post(route('impersonate.leave'))->assertRedirect(route($user->homeRoute()));
});

it('resolves the password.confirm alias to the Inertia-aware middleware', function (): void {
    expect(app('router')->getMiddleware()['password.confirm'])->toBe(RequirePasswordForInertia::class);
});

it('answers a stale Inertia write with 423 and does not run it', function (): void {
    actingAsAdmin();

    $this->post(route('admin.roles.store'), ['name' => 'Nope', 'level' => 10, 'permissions' => []], ['X-Inertia' => 'true'])
        ->assertStatus(423)
        ->assertJson(['confirm' => true])
        ->assertHeaderMissing('X-Inertia');

    expect(Role::query()->where('name', 'Nope')->exists())->toBeFalse();
    expect(session()->has('url.intended'))->toBeFalse();
});

it('answers a stale Inertia PUT and DELETE with 423 too', function (): void {
    actingAsAdmin();
    $role = makePanelRole('cashier', FoundationPanel::Admin, false, 10);

    $this->put(route('admin.roles.update', $role), ['name' => 'Renamed', 'level' => 10, 'permissions' => []], ['X-Inertia' => 'true'])
        ->assertStatus(423)
        ->assertJson(['confirm' => true]);
    $this->delete(route('admin.roles.destroy', $role), [], ['X-Inertia' => 'true'])
        ->assertStatus(423)
        ->assertJson(['confirm' => true]);

    expect($role->fresh()->name)->toBe('cashier');
});

it('lets an Inertia write through while the confirmation is fresh', function (): void {
    actingAsAdmin();

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('admin.roles.store'), ['name' => 'Supervisor', 'level' => 10, 'permissions' => []], ['X-Inertia' => 'true'])
        ->assertRedirect(route('admin.roles.index'));
});

it('lets a stale precognitive validation through without asking', function (): void {
    actingAsAdmin();

    $this->post(route('admin.roles.store'), ['name' => 'Nope'], ['X-Inertia' => 'true', 'Precognition' => 'true', 'Precognition-Validate-Only' => 'name'])
        ->assertNoContent()
        ->assertHeader('Precognition', 'true');

    expect(Role::query()->where('name', 'Nope')->exists())->toBeFalse();
});

it('still asks on a route without precognition when the header is sent', function (): void {
    actingAsAdmin();

    $target = User::factory()->create();
    $target->assignRole(makePanelRole('cashier', FoundationPanel::Admin, false, 10));

    $this->post(route('impersonate.start', $target), [], ['X-Inertia' => 'true', 'Precognition' => 'true'])
        ->assertStatus(423);

    expect(session()->has('impersonated_by'))->toBeFalse();
});

it('keeps redirecting a stale plain post to the confirm screen', function (): void {
    actingAsAdmin();

    $this->post(route('admin.roles.store'), ['name' => 'Nope', 'level' => 10, 'permissions' => []])
        ->assertRedirect(route('password.confirm'));
});

it('keeps the stock 423 for a JSON caller that is not Inertia', function (): void {
    actingAsAdmin();

    $this->postJson(route('admin.roles.store'), ['name' => 'Nope', 'level' => 10, 'permissions' => []])
        ->assertStatus(423)
        ->assertJsonMissing(['confirm' => true]);
});

it('reads the confirmation window from auth.password_timeout', function (): void {
    config(['auth.password_timeout' => 60]);
    actingAsAdmin();

    $this->withSession(['auth.password_confirmed_at' => time() - 61])
        ->post(route('admin.roles.store'), ['name' => 'Late', 'level' => 10, 'permissions' => []], ['X-Inertia' => 'true'])
        ->assertStatus(423);

    $this->withSession(['auth.password_confirmed_at' => time() - 30])
        ->post(route('admin.roles.store'), ['name' => 'Soon', 'level' => 10, 'permissions' => []], ['X-Inertia' => 'true'])
        ->assertRedirect(route('admin.roles.index'));
});

it('confirms a JSON password check with 204 and stamps the session', function (): void {
    actingAsAdmin();

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertNoContent();

    expect(session('auth.password_confirmed_at'))->toBeGreaterThan(time() - 5);
});

it('rejects a wrong JSON password with 422 on the password key and no stamp', function (): void {
    actingAsAdmin();

    $this->postJson(route('password.confirm.store'), ['password' => 'not-the-password'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('password');

    expect(session('auth.password_confirmed_at'))->toBeNull();
});

it('still redirects a form post to the intended URL', function (): void {
    actingAsAdmin();

    $this->withSession(['url.intended' => url('/somewhere')])
        ->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(url('/somewhere'));
});

it('throttles the JSON password check', function (): void {
    actingAsAdmin();

    foreach (range(1, 6) as $ignored) {
        $this->postJson(route('password.confirm.store'), ['password' => 'not-the-password'])
            ->assertUnprocessable();
    }

    $this->postJson(route('password.confirm.store'), ['password' => 'password'])
        ->assertTooManyRequests();
});

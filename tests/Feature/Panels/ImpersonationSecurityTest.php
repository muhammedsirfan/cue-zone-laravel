<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\StatusEnum;
use App\Models\Role;
use App\Models\User;

/**
 * A role holding NO permissions.
 *
 * `makePanelRole()` grants every permission, which is convenient elsewhere but
 * would make a permission-subset assertion vacuous.
 */
function bareRole(string $name, int $level, bool $canDelegate = false): Role
{
    foreach (App\Enums\PermissionEnum::all() as $permission) {
        Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate($name, 'web');
    $role->forceFill([
        'panel' => FoundationPanel::Admin->value,
        'can_delegate' => $canDelegate,
        'level' => $level,
    ])->save();

    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

function impersonationUser(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user->fresh();
}

// Two properties that were silently absent: the step-up does not follow the
// identity switch, and impersonation cannot be used to acquire permissions.

it('ends the impersonation and signs out when the impersonator is disabled mid-session', function (): void {
    $actor = impersonationUser(bareRole('lead', 60));
    $actor->givePermissionTo('impersonate.users');
    $target = impersonationUser(bareRole('junior', 10));

    $this->actingAs($actor);
    $this->post(route('impersonate.start', $target))->assertRedirect();

    // Without this the session survives: the target is enabled, and the
    // impersonator — the account actually being acted on — is never consulted.
    User::query()->whereKey($actor->getKey())->update(['status' => StatusEnum::Disabled->value]);

    $this->post(route('impersonate.leave'))->assertRedirect(route('login'));
    $this->assertGuest('web');
});

it('keeps the impersonation alive while the impersonator stays active', function (): void {
    $actor = impersonationUser(bareRole('lead', 60));
    $actor->givePermissionTo('impersonate.users');
    $target = impersonationUser(bareRole('junior', 10));

    $this->actingAs($actor);
    $this->post(route('impersonate.start', $target));

    $this->post(route('impersonate.leave'))->assertRedirect();
    $this->assertAuthenticatedAs($actor->fresh());
});

it('clears the password confirmation when assuming another identity', function (): void {
    $actor = impersonationUser(bareRole('lead', 60));
    $actor->givePermissionTo('impersonate.users');
    $target = impersonationUser(bareRole('junior', 10));

    $this->actingAs($actor);
    // The step-up the impersonate route itself required, as the ACTOR.
    session(['auth.password_confirmed_at' => now()->timestamp]);

    $this->post(route('impersonate.start', $target))->assertRedirect();

    // Carrying it across would let the impersonator reach every step-up-gated
    // write as the target without knowing that person's password.
    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

it('clears the password confirmation again on the way back', function (): void {
    $actor = impersonationUser(bareRole('lead', 60));
    $actor->givePermissionTo('impersonate.users');
    $target = impersonationUser(bareRole('junior', 10));

    $this->actingAs($actor);
    $this->post(route('impersonate.start', $target));
    session(['auth.password_confirmed_at' => now()->timestamp]);

    $this->post(route('impersonate.leave'))->assertRedirect();

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

it('refuses to impersonate someone holding a permission the actor lacks', function (): void {
    // Rank and permissions are chosen independently, so outranking someone does
    // not imply superseding them.
    $actor = impersonationUser(bareRole('auditor', 49));
    $actor->givePermissionTo('impersonate.users');

    $target = impersonationUser(bareRole('cashier', 10));
    $target->givePermissionTo('read.devices');

    expect($actor->fresh()->canImpersonateUser($target->fresh()))->toBeFalse();
});

it('still allows impersonating someone whose permissions the actor already holds', function (): void {
    $actor = impersonationUser(bareRole('auditor', 49));
    $actor->givePermissionTo(['impersonate.users', 'read.devices']);

    $target = impersonationUser(bareRole('cashier', 10));
    $target->givePermissionTo('read.devices');

    expect($actor->fresh()->canImpersonateUser($target->fresh()))->toBeTrue();
});

it('refuses to impersonate a delegator when the actor is not one', function (): void {
    // `can_delegate` lives on the ROLE, not on any permission, and it gates every
    // method of UserPolicy and RolePolicy — so a strict permission subset does
    // not imply a strict authority subset.
    $actor = impersonationUser(bareRole('senior', 60, false));
    $actor->givePermissionTo(['impersonate.users', 'read.users', 'update.users']);

    $target = impersonationUser(bareRole('delegator', 10, true));
    $target->givePermissionTo(['read.users', 'update.users']);

    expect($actor->fresh()->canImpersonateUser($target->fresh()))->toBeFalse();
});

it('allows impersonating a delegator when the actor is also one', function (): void {
    $actor = impersonationUser(bareRole('senior', 60, true));
    $actor->givePermissionTo(['impersonate.users', 'read.users']);

    $target = impersonationUser(bareRole('delegator', 10, true));
    $target->givePermissionTo(['read.users']);

    expect($actor->fresh()->canImpersonateUser($target->fresh()))->toBeTrue();
});

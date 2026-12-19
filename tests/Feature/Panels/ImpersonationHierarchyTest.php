<?php

declare(strict_types=1);

use App\Contracts\Panel;
use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\PermissionEnum;
use App\Enums\StatusEnum;
use App\Models\Role;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;

/**
 * The impersonation hierarchy, entirely within the panel the foundation ships.
 *
 * Every case here uses dynamic sub-roles rather than a second built-in role, so
 * it holds for a project with a single panel. Cases that genuinely need two
 * panels, or a non-super main user, live in Feature/Demo/Panels.
 *
 * @param  list<string>  $permissions
 */
function adminSubRole(string $name, int $level, array $permissions): Role
{
    foreach (PermissionEnum::all() as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate($name, 'web');
    $role->forceFill(['panel' => FoundationPanel::Admin->value, 'can_delegate' => false, 'level' => $level])->save();
    $role->syncPermissions($permissions);

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $role;
}

function userWithRole(Role $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

const IMPERSONATE = 'impersonate.users';

// Sub-roles get dashboard access so an impersonated sub-user lands on the panel
// dashboard — `User::homeRoute()` falls back to the profile page without it.
const DASHBOARD = 'access.dashboard';

it('lets the super-admin impersonate a sub-user and then leave', function (): void {
    actingAsAdmin();
    $target = userWithRole(adminSubRole('cashier', 10, [DASHBOARD]));

    $this->post(route('impersonate.start', $target))
        ->assertRedirect(route('admin.dashboard'));

    expect(auth()->id())->toBe($target->id);

    $this->post(route('impersonate.leave'))->assertRedirect(route('admin.dashboard'));
});

it('lets a sub-user with the impersonate permission impersonate a lower sub-user', function (): void {
    actingAs(userWithRole(adminSubRole('supervisor', 30, [DASHBOARD, IMPERSONATE])));

    $cashier = userWithRole(adminSubRole('cashier', 10, [DASHBOARD]));

    $this->post(route('impersonate.start', $cashier))
        ->assertRedirect(route('admin.dashboard'));
});

it('forbids a sub-user without the impersonate permission', function (): void {
    actingAs(userWithRole(adminSubRole('lead', 30, [DASHBOARD])));

    $cashier = userWithRole(adminSubRole('cashier', 10, [DASHBOARD]));

    $this->post(route('impersonate.start', $cashier))->assertForbidden();
    expect(session()->has('impersonated_by'))->toBeFalse();
});

it('forbids impersonating a user at an equal or higher level', function (): void {
    actingAs(userWithRole(adminSubRole('supervisor', 30, [DASHBOARD, IMPERSONATE])));

    $peer = userWithRole(adminSubRole('peer', 30, [DASHBOARD]));

    $this->post(route('impersonate.start', $peer))->assertForbidden();
});

it('never lets a super-admin be impersonated', function (): void {
    actingAsAdmin();
    $otherAdmin = userWithRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    $this->post(route('impersonate.start', $otherAdmin))->assertForbidden();
});

it('forbids impersonating yourself', function (): void {
    $supervisor = userWithRole(adminSubRole('supervisor', 30, [DASHBOARD, IMPERSONATE]));
    actingAs($supervisor);

    $this->post(route('impersonate.start', $supervisor))->assertForbidden();
});

it('forbids impersonating an inactive user', function (): void {
    actingAs(userWithRole(adminSubRole('supervisor', 30, [DASHBOARD, IMPERSONATE])));

    $inactive = userWithRole(adminSubRole('cashier', 10, [DASHBOARD]));
    $inactive->update(['status' => StatusEnum::Disabled->value]);

    $this->post(route('impersonate.start', $inactive))->assertForbidden();
});

it('offers impersonate.users to a delegator but never the other user actions', function (): void {
    // `impersonate.users` is the one Users action a main user may hand to a
    // sub-role; the management actions stay with built-in roles.
    $assignable = Permission::query()->whereIn('id', actingAsAdmin()->assignablePermissionIds())->pluck('name');

    expect($assignable)->toContain(IMPERSONATE)
        ->and($assignable)->not->toContain('read.users');
});

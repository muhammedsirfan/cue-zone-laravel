<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\ProjectPanel;
use App\Models\Role;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\PermissionsSeeder;
use Inertia\Testing\AssertableInertia;
use OwenIt\Auditing\Models\Audit;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\EditableRoleFixture;
use Tests\Fixtures\LockedEditableRoleFixture;

beforeEach(function (): void {
    Roles::fake(...EditableRoleFixture::cases(), ...LockedEditableRoleFixture::cases());
});

afterEach(function (): void {
    Roles::flushFakes();
});

function editableDeputy(): Role
{
    test()->seed(PermissionsSeeder::class);

    return Role::findByName(EditableRoleFixture::Deputy->value);
}

/**
 * @return list<string>
 */
function heldBy(Role $role): array
{
    return $role->fresh()->permissions->pluck('name')->sort()->values()->all();
}

/**
 * @param  list<string>  $names
 * @return list<int>
 */
function permissionIds(array $names): array
{
    // In the order asked for: unordered rows come back in any order, and the
    // tests point at a specific index.
    $ids = Permission::query()->whereIn('name', $names)->pluck('id', 'name');

    return array_values(array_filter(array_map(fn (string $name): ?int => $ids[$name] ?? null, $names)));
}

it('gives a built-in role an editable part only when it lists delegatable permissions', function (): void {
    expect(Roles::editablePart(EditableRoleFixture::Deputy))->toBe(['access.dashboard', 'access.settings'])
        ->and(Roles::editablePart(LockedEditableRoleFixture::NothingEditable))->toBeNull()
        ->and(Roles::editablePart(LockedEditableRoleFixture::ManagementOnly))->toBeNull()
        ->and(Roles::editablePart(FoundationRole::Admin))->toBeNull();
});

it('never gives an editable part to a built-in role whose fixed part is all permissions', function (): void {
    expect(LockedEditableRoleFixture::AllPermissions->permissions())->toBeNull()
        ->and(LockedEditableRoleFixture::AllPermissions->editablePermissions())->toBe(['access.settings'])
        ->and(Roles::editablePart(LockedEditableRoleFixture::AllPermissions))->toBeNull();
});

it('lets the super-admin edit the editable part and keeps the fixed part', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits', 'access.settings']),
    ])->assertRedirect();

    expect(heldBy($role))->toBe(['access.settings', 'read.audits']);
});

it('restores the fixed part when a request leaves it out', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['access.dashboard']),
    ])->assertRedirect();

    expect(heldBy($role))->toBe(['access.dashboard', 'read.audits']);
});

it('drops a permission outside the fixed and editable parts', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits', 'access.dashboard', 'read.products']),
    ])->assertRedirect();

    expect(heldBy($role))->toBe(['access.dashboard', 'read.audits']);
});

it('treats an explicit null permission list as empty', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), ['name' => 'deputy-fixture', 'permissions' => null])
        ->assertRedirect();

    expect(heldBy($role))->toBe(['read.audits']);
});

it('ignores a submitted name, level and panel on a built-in role', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'renamed',
        'level' => 5,
        'panel' => 'other',
        'permissions' => permissionIds(['read.audits']),
    ])->assertRedirect();

    $role->refresh();

    expect($role->name)->toBe('deputy-fixture')
        ->and($role->level)->toBe(EditableRoleFixture::Deputy->level())
        ->and($role->panel)->toBe(FoundationPanel::Admin);
});

it('accepts an update that omits the name of a built-in role', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), ['permissions' => permissionIds(['read.audits'])])
        ->assertRedirect();

    expect(heldBy($role))->toBe(['read.audits']);
});

it('refuses a user who is not the super-admin, even a delegator holding every permission', function (): void {
    actingAsAdmin();
    $role = editableDeputy();
    $delegator = User::factory()->create();
    $delegator->assignRole(makePanelRole(EditableRoleFixture::Conservative->value, FoundationPanel::Admin, true));
    $this->actingAs($delegator);

    $this->get(route('admin.roles.index'))->assertOk();
    $this->get(route('admin.roles.edit', $role))->assertForbidden();
    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits']),
    ])->assertForbidden();

    expect(heldBy($role))->toBe(['access.dashboard', 'access.settings', 'read.audits']);
});

it('refuses to edit a built-in role without an editable part, even for the super-admin', function (LockedEditableRoleFixture|FoundationRole $locked): void {
    actingAsAdmin();
    $role = makePanelRole($locked->value, FoundationPanel::Admin, true);
    $before = heldBy($role);

    $this->get(route('admin.roles.edit', $role))->assertForbidden();
    $this->put(route('admin.roles.update', $role), ['name' => $role->name, 'permissions' => []])->assertForbidden();

    expect(heldBy($role))->toBe($before);
})->with([
    'nothing editable' => LockedEditableRoleFixture::NothingEditable,
    'management only' => LockedEditableRoleFixture::ManagementOnly,
    'all permissions fixed part' => LockedEditableRoleFixture::AllPermissions,
    'super-admin' => FoundationRole::Admin,
]);

it('never deletes a built-in role', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();
});

it('offers the matrix the fixed and editable parts and marks the fixed ids', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->get(route('admin.roles.edit', $role))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('shared/roles/edit')
            ->where('lockedPermissionIds', permissionIds(['read.audits']))
            ->where('permissionGroups', fn ($groups): bool => collect($groups)
                ->flatMap(fn (array $group): array => $group['entities'])
                ->flatMap(fn (array $entity): array => $entity['actions'])
                ->pluck('name')
                ->sort()
                ->values()
                ->all() === ['access.dashboard', 'access.settings', 'read.audits']));
});

it('records the permission change in the audit trail', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits']),
    ])->assertRedirect();

    $audit = Audit::query()->where('event', 'permissions.revoked')->latest('id')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->new_values['names'])->toContain('access.dashboard', 'access.settings');
});

it('lists a built-in role with an editable part for the super-admin only', function (): void {
    actingAsAdmin();
    editableDeputy();
    makePanelRole(LockedEditableRoleFixture::NothingEditable->value, FoundationPanel::Admin, true);

    $this->get(route('admin.roles.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('roles', fn ($roles): bool => collect($roles)->pluck('name')->sort()->values()->all() === [
            'conservative-fixture', 'deputy-fixture', 'outpost-fixture', 'selective-fixture',
        ]));

    $delegator = User::factory()->create();
    $delegator->assignRole(makePanelRole(EditableRoleFixture::Conservative->value, FoundationPanel::Admin, true));
    $this->actingAs($delegator);

    $this->get(route('admin.roles.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('roles', fn ($roles): bool => collect($roles)->isEmpty()));
});

it('lists an editable built-in role of another panel for the super-admin, with its panel', function (): void {
    actingAsAdmin();
    editableDeputy();

    $this->get(route('admin.roles.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('roles', fn ($roles): bool => collect($roles)->pluck('panel', 'name')->only(['outpost-fixture', 'deputy-fixture'])->all() === [
            'deputy-fixture' => 'admin',
            'outpost-fixture' => 'vendor',
        ]));
});

it('refuses a staff-panel main user and a sub-role holder with roles.update on a built-in role', function (): void {
    actingAsAdmin();
    $deputy = editableDeputy();
    $outpost = Role::findByName(EditableRoleFixture::Outpost->value);

    $staffMain = User::factory()->create();
    $staffMain->assignRole(makePanelRole(EditableRoleFixture::Outpost->value, ProjectPanel::Vendor, true));

    $subRole = makePanelRole('helper-sub-role', FoundationPanel::Admin, false, 1);
    $subRole->syncPermissions(['update.roles', 'read.roles']);
    $subHolder = User::factory()->create();
    $subHolder->assignRole($subRole);

    $deputyBefore = heldBy($deputy);
    $outpostBefore = heldBy($outpost);

    $attempts = [
        [$staffMain, 'staff.roles.edit', 'staff.roles.update', $outpost],
        [$staffMain, 'staff.roles.edit', 'staff.roles.update', $deputy],
        [$subHolder, 'admin.roles.edit', 'admin.roles.update', $deputy],
        [$subHolder, 'admin.roles.edit', 'admin.roles.update', $outpost],
    ];

    foreach ($attempts as [$user, $edit, $update, $target]) {
        $this->actingAs($user);

        $this->get(route($edit, $target))->assertForbidden();
        $this->put(route($update, $target), [
            'name' => $target->name,
            'permissions' => permissionIds(['read.audits']),
        ])->assertForbidden();
    }

    expect(heldBy($deputy))->toBe($deputyBefore)
        ->and(heldBy($outpost))->toBe($outpostBefore);
})->group('demo'); // Needs vendor.roles.* routes, which arrive with vendor staff roles in Phase 3.

it('never writes name, level, panel or guard on a built-in role', function (): void {
    actingAsAdmin();
    $role = editableDeputy();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'renamed',
        'level' => 1,
        'panel' => 'staff',
        'guard_name' => 'api',
        'can_delegate' => false,
        'permissions' => permissionIds(['read.audits']),
    ])->assertRedirect();

    $role->refresh();

    expect($role->name)->toBe('deputy-fixture')
        ->and($role->level)->toBe(97)
        ->and($role->panel)->toBe(FoundationPanel::Admin)
        ->and($role->guard_name)->toBe('web')
        ->and($role->can_delegate)->toBeTrue();
});

it('rejects a non-delegatable permission id and leaves the role untouched', function (): void {
    actingAsAdmin();
    $role = editableDeputy();
    $before = heldBy($role);

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits', 'access.dashboard', 'update.roles']),
    ])->assertSessionHasErrors('permissions.2');

    expect(heldBy($role))->toBe($before);
});

it('applies an edit to a holder of the role immediately despite the permission cache', function (): void {
    actingAsAdmin();
    $role = editableDeputy();
    $holder = User::factory()->create();
    $holder->assignRole($role);

    expect($holder->can('access.settings'))->toBeTrue();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['read.audits']),
    ])->assertRedirect();

    $holder = User::query()->find($holder->id);

    expect($holder->can('access.settings'))->toBeFalse()
        ->and($holder->can('read.audits'))->toBeTrue();

    $this->put(route('admin.roles.update', $role), [
        'name' => 'deputy-fixture',
        'permissions' => permissionIds(['access.settings']),
    ])->assertRedirect();

    expect(User::query()->find($holder->id)->can('access.settings'))->toBeTrue();
});

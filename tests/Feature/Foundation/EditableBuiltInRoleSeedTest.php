<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Enums\PermissionEnum;
use App\Models\Role;
use App\Support\Roles;
use Database\Seeders\PermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\EditableRoleFixture;

afterEach(function (): void {
    Roles::flushFakes();
});

function seedEditableFixture(EditableRoleFixture $fixture = EditableRoleFixture::Deputy): Role
{
    Roles::fake($fixture);
    test()->seed(PermissionsSeeder::class);

    return Role::findByName($fixture->value)->load('permissions');
}

/**
 * @return list<string>
 */
function seededPermissionNames(Role $role): array
{
    return $role->permissions->pluck('name')->sort()->values()->all();
}

it('creates the role with its fixed part and its default editable part', function (): void {
    expect(seededPermissionNames(seedEditableFixture()))
        ->toBe(['access.dashboard', 'access.settings', 'read.audits']);
});

it('keeps what the super-admin removed from the editable part on a later seed', function (): void {
    seedEditableFixture()->revokePermissionTo('access.settings');

    expect(seededPermissionNames(seedEditableFixture()))->toBe(['access.dashboard', 'read.audits']);
});

it('keeps what the super-admin added to the editable part on a later seed', function (): void {
    $role = seedEditableFixture();
    $role->syncPermissions(['read.audits']);
    $role->givePermissionTo('access.settings');

    expect(seededPermissionNames(seedEditableFixture()))->toBe(['access.settings', 'read.audits']);
});

it('always restores the fixed part', function (): void {
    seedEditableFixture()->revokePermissionTo('read.audits');

    expect(seedEditableFixture()->permissions->pluck('name'))->toContain('read.audits');
});

it('drops a permission outside the fixed and editable parts on a later seed', function (): void {
    seedEditableFixture()->givePermissionTo('read.users');

    expect(seedEditableFixture()->permissions->pluck('name'))->not->toContain('read.users');
});

it('grants a permission created by the seed run to an existing role only when it opts in', function (): void {
    foreach ([EditableRoleFixture::Deputy, EditableRoleFixture::Conservative] as $fixture) {
        seedEditableFixture($fixture)->revokePermissionTo('access.settings');
    }
    Roles::fake(EditableRoleFixture::Deputy, EditableRoleFixture::Conservative);
    Permission::query()->where('name', 'access.settings')->delete();

    $this->seed(PermissionsSeeder::class);

    expect(Role::findByName(EditableRoleFixture::Deputy->value)->permissions->pluck('name'))->toContain('access.settings')
        ->and(Role::findByName(EditableRoleFixture::Conservative->value)->permissions->pluck('name'))->not->toContain('access.settings');
});

it('gives a new role only its defaults on a fresh install, even when every permission is created now', function (): void {
    expect(Permission::query()->count())->toBe(0)
        ->and(seededPermissionNames(seedEditableFixture(EditableRoleFixture::Selective)))
        ->toBe(['access.dashboard', 'read.audits']);
});

it('keeps what an existing role that adopts the contract holds within the allowed set', function (): void {
    $this->seed(PermissionsSeeder::class);
    $role = makePanelRole(EditableRoleFixture::Selective->value, FoundationPanel::Admin, true);
    $role->syncPermissions(['read.audits', 'access.settings', 'read.users']);

    expect(seededPermissionNames(seedEditableFixture(EditableRoleFixture::Selective)))
        ->toBe(['access.settings', 'read.audits']);
});

it('a super-admin who cleared the editable part keeps it cleared after a re-seed', function (): void {
    seedEditableFixture()->syncPermissions(['read.audits']);

    expect(seededPermissionNames(seedEditableFixture()))->toBe(['read.audits']);
});

it('keeps an edited selection of an existing role over its defaults', function (): void {
    seedEditableFixture(EditableRoleFixture::Selective)->syncPermissions(['read.audits', 'access.settings']);

    expect(seededPermissionNames(seedEditableFixture(EditableRoleFixture::Selective)))
        ->toBe(['access.settings', 'read.audits']);
});

it('still gives the super-admin every permission on each seed', function (): void {
    $this->seed(PermissionsSeeder::class);

    expect(Role::findByName(FoundationRole::Admin->value)->permissions()->count())->toBe(count(PermissionEnum::all()));
});

it('grants a permission created by the seed run itself to a role that opts in', function (): void {
    Roles::fake(...EditableRoleFixture::cases());
    $this->seed(PermissionsSeeder::class);
    Role::findByName(EditableRoleFixture::Deputy->value)->revokePermissionTo('access.settings');
    Role::findByName(EditableRoleFixture::Conservative->value)->revokePermissionTo('access.settings');
    Permission::query()->where('name', 'access.settings')->delete();

    $this->seed(PermissionsSeeder::class);

    expect(Role::findByName(EditableRoleFixture::Deputy->value)->permissions->pluck('name'))->toContain('access.settings')
        ->and(Role::findByName(EditableRoleFixture::Conservative->value)->permissions->pluck('name'))->not->toContain('access.settings');
});

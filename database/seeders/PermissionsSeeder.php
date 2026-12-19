<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Contracts\HasEditablePermissions;
use App\Contracts\Role as RoleContract;
use App\Enums\FoundationRole;
use App\Enums\PermissionEnum;
use App\Models\Role;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final class PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = PermissionEnum::all();
        $createdNow = array_values(array_diff($permissions, Permission::query()->pluck('name')->all()));

        Permission::query()->whereNotIn('name', $permissions)->delete();

        // A query-builder delete fires no model events, so Spatie never flushes
        // its cache — a permission removed from the enum stayed grantable from
        // cache for up to permission.cache.expiration_time.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        foreach (Roles::all() as $builtIn) {
            $this->seedBuiltInRole($builtIn, $permissions, $createdNow);
        }

        $this->assignDefaultAdmin();
    }

    /**
     * Create/refresh a built-in role from its static code definition. Its panel,
     * delegation flag, and fixed permission set all come from {@see RoleContract};
     * they are never editable through the dashboard. A role that also implements
     * {@see HasEditablePermissions} keeps the editable part the super-admin set,
     * bounded to delegatable permissions. The role starts with
     * `defaultEditablePermissions()` only when this run creates its row; an
     * existing role keeps what it holds within the fixed and editable parts, even
     * when that is nothing. A permission created by this run is added only to a
     * role that already existed and whose `grantsNewEditablePermissions()` is true.
     *
     * @param  list<string>  $allPermissions
     * @param  list<string>  $createdNow  permissions this run created
     */
    private function seedBuiltInRole(RoleContract $builtIn, array $allPermissions, array $createdNow): void
    {
        $role = Role::query()->firstOrCreate(['name' => $builtIn->value, 'guard_name' => 'web']);
        $isNew = $role->wasRecentlyCreated;

        $role->forceFill([
            'panel' => $builtIn->panel()->value,
            'can_delegate' => $builtIn->canDelegate(),
            'level' => $builtIn->level(),
        ])->save();

        $editable = [];

        if ($builtIn instanceof HasEditablePermissions) {
            $part = Roles::editablePart($builtIn) ?? [];
            $kept = $isNew ? $builtIn->defaultEditablePermissions() : $role->permissions()->pluck('name')->all();
            $added = ! $isNew && $builtIn->grantsNewEditablePermissions() ? $createdNow : [];
            $editable = array_values(array_intersect($part, [...$kept, ...$added]));
        }

        // A null permission set means "all" (the super-admin).
        $role->syncPermissions(array_values(array_unique([...($builtIn->permissions() ?? $allPermissions), ...$editable])));

        // Null when a test calls this directly, outside `db:seed`.
        $this->command?->info("Built-in role '{$builtIn->value}' seeded (panel: {$builtIn->panel()->value}).");
    }

    /**
     * Grant the default env user the super-admin (admin) role.
     */
    private function assignDefaultAdmin(): void
    {
        $user = User::query()->where('email', config('auth.seed.email'))->first();

        if ($user === null) {
            $this->command->info('Admin user not found. Please run AdminUserSeeder first.');

            return;
        }

        $user->assignRole(FoundationRole::Admin->value);
        $this->command->info("Admin role assigned to user: {$user->name} ({$user->email})");
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FoundationRole;
use App\Enums\ProjectRole;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
final class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    private static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'status' => 1, // Default to active
            'locale' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user chose a web language.
     */
    public function withLocale(string $locale): static
    {
        return $this->state(fn (array $attributes): array => [
            'locale' => $locale,
        ]);
    }

    /**
     * Indicate that the user should be inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 0,
        ]);
    }

    /**
     * Give the user the super-admin role.
     *
     * A bare `User::factory()` holds NO role, which is not a state any real
     * operator is in — every one of them reached the app through a panel. Code
     * that derives authority from the role (audience scoping, impersonation,
     * `homeRoute()`) therefore sees something production never produces, and a
     * test built on it can pass for the wrong reason. Roles are not seeded under
     * `RefreshDatabase`, so this builds the one it needs.
     *
     * No permissions are attached: `Gate::before` short-circuits every check for
     * this role, and `isSuperAdmin()` only asks whether it is held.
     */
    public function superAdmin(): static
    {
        return $this->afterCreating(function (User $user): void {
            $admin = FoundationRole::Admin;

            $role = Role::findOrCreate($admin->value, 'web');
            $role->forceFill([
                'panel' => $admin->panel()->value,
                'can_delegate' => $admin->canDelegate(),
                'level' => $admin->level(),
            ])->save();

            $user->assignRole($role);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }

    /**
     * Make the user the Vendor Admin of the given vendor (or a new one), with the
     * role built the same way the seeder builds it.
     */
    public function vendorAdmin(?Vendor $vendor = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'vendor_id' => $vendor instanceof Vendor ? $vendor->id : Vendor::factory(),
        ])->afterCreating(function (User $user): void {
            $vendorAdmin = ProjectRole::VendorAdmin;

            $role = Role::findOrCreate($vendorAdmin->value, 'web');
            $role->forceFill([
                'panel' => $vendorAdmin->panel()->value,
                'can_delegate' => $vendorAdmin->canDelegate(),
                'level' => $vendorAdmin->level(),
            ])->save();
            $permissions = $vendorAdmin->permissions() ?? [];

            foreach ($permissions as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            $role->syncPermissions($permissions);

            $user->assignRole($role);

            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}

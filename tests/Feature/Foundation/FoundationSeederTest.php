<?php

declare(strict_types=1);

use App\Enums\FoundationRole;
use App\Models\Role;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\FoundationSeeder;

// The foundation's own seeding is separated from DatabaseSeeder so a project can
// own its seeder list without losing permissions and the super-admin.

it('creates every built-in role from its code definition', function (): void {
    $this->seed(FoundationSeeder::class);

    foreach (Roles::all() as $builtIn) {
        $role = Role::query()->where('name', $builtIn->value)->first();

        expect($role)->not->toBeNull()
            ->and($role->panel)->toBe($builtIn->panel())
            ->and($role->level)->toBe($builtIn->level())
            ->and($role->can_delegate)->toBe($builtIn->canDelegate());
    }
});

it('creates the default admin holding the super-admin role', function (): void {
    $this->seed(FoundationSeeder::class);

    $admin = User::query()->where('email', env('DEFAULT_USER_EMAIL'))->first();

    expect($admin)->not->toBeNull()
        ->and($admin->hasRole(FoundationRole::Admin->value))->toBeTrue();
});

it('can run twice without duplicating roles', function (): void {
    // `migrate --seed` on an existing database is routine; a second run must be
    // a no-op rather than a unique-constraint error.
    $this->seed(FoundationSeeder::class);
    $this->seed(FoundationSeeder::class);

    expect(Role::query()->where('name', FoundationRole::Admin->value)->count())->toBe(1);
});

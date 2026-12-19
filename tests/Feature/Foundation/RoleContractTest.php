<?php

declare(strict_types=1);

use App\Enums\PermissionEnum;
use App\Support\Panels;
use App\Support\Roles;

// Built-in roles are defined in code across two enums. These invariants are what
// the seeder, the policies and the impersonation hierarchy all assume.

it('gives every built-in role a panel the app actually serves', function (): void {
    foreach (Roles::all() as $role) {
        expect(Panels::all())->toContain($role->panel());
    }
});

it('grants every built-in role only permissions the app defines', function (): void {
    // Collected rather than asserted inside the loop: a foundation with only
    // the super-admin (whose permission set is null, meaning "all") would run an
    // empty loop and assert nothing, which reads as a passing test.
    $defined = PermissionEnum::all();
    $undefined = [];

    foreach (Roles::all() as $role) {
        foreach ($role->permissions() ?? [] as $permission) {
            if (! in_array($permission, $defined, true)) {
                $undefined[] = "{$role->value}: {$permission}";
            }
        }
    }

    expect($undefined)->toBe([]);
});

it('ranks every built-in role above the sub-roles of its panel', function (): void {
    foreach (Roles::all() as $role) {
        expect($role->level())->toBeGreaterThan(0);
    }
});

it('never gives two built-in roles in one panel the same level', function (): void {
    // Impersonation compares levels, so a tie would let two main users
    // impersonate each other.
    $levels = [];

    foreach (Roles::all() as $role) {
        $key = $role->panel()->value;
        expect($levels[$key] ?? [])->not->toContain($role->level());
        $levels[$key][] = $role->level();
    }
});

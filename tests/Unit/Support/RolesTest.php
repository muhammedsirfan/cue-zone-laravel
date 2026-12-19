<?php

declare(strict_types=1);

use App\Enums\FoundationRole;
use App\Enums\ProjectRole;
use App\Support\Roles;

it('lists every foundation and project role', function (): void {
    $all = Roles::all();

    foreach (FoundationRole::cases() as $case) {
        expect($all)->toContain($case);
    }

    foreach (ProjectRole::cases() as $case) {
        expect($all)->toContain($case);
    }

    expect($all)->toHaveCount(count(FoundationRole::cases()) + count(ProjectRole::cases()));
});

it('resolves the super-admin role by value', function (): void {
    expect(Roles::tryFrom('admin'))->toBe(FoundationRole::Admin);
});

it('returns null for a role that is not built in', function (): void {
    // Sub-roles created through the dashboard must never resolve here, or they
    // would be treated as main users.
    expect(Roles::tryFrom('editor'))->toBeNull();
});

it('never defines the same value twice across the two enums', function (): void {
    $values = Roles::values();

    expect($values)->toBe(array_unique($values));
});

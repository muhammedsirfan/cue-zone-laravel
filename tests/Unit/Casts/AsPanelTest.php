<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\Role;

// Eloquent's built-in enum cast names one concrete enum class, which the
// foundation/project split no longer has. This cast resolves across both.

it('reads a stored panel value back as its enum case', function (): void {
    $role = new Role;
    $role->forceFill(['panel' => 'admin']);

    expect($role->panel)->toBe(FoundationPanel::Admin);
});

it('accepts an enum case when setting the panel', function (): void {
    $role = new Role;
    $role->forceFill(['panel' => FoundationPanel::Admin]);

    expect($role->panel)->toBe(FoundationPanel::Admin)
        ->and($role->getAttributes()['panel'])->toBe('admin');
});

it('reads a panel that no longer exists as null', function (): void {
    // A project can remove a panel while rows still reference it; that must not
    // throw on every read of the roles table.
    $role = new Role;
    $role->forceFill(['panel' => 'retired-panel']);

    expect($role->panel)->toBeNull();
});

it('reads a missing panel as null', function (): void {
    $role = new Role;
    $role->forceFill(['panel' => null]);

    expect($role->panel)->toBeNull();
});

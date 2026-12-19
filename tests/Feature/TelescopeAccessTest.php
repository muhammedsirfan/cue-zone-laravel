<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

// Telescope records every query, request payload and exception. Gate access by
// "oldest account" quietly handed that to whoever came next in line.

it('lets a super admin view Telescope', function (): void {
    $admin = actingAsAdmin();

    expect(Gate::forUser($admin)->allows('viewTelescope'))->toBeTrue();
});

it('denies a non super admin who happens to be the oldest user', function (): void {
    $oldest = User::factory()->create();
    $oldest->assignRole(makePanelRole('auditor', FoundationPanel::Admin, false, 49));

    expect($oldest->fresh()->isSuperAdmin())->toBeFalse()
        ->and(Gate::forUser($oldest->fresh())->allows('viewTelescope'))->toBeFalse();
});

it('does not promote the next oldest user when the first account is deleted', function (): void {
    $first = User::factory()->create();
    $first->delete();

    $next = User::factory()->create();
    $next->assignRole(makePanelRole('staff', FoundationPanel::Admin, false, 20));

    expect($next->fresh()->isSuperAdmin())->toBeFalse()
        ->and(Gate::forUser($next->fresh())->allows('viewTelescope'))->toBeFalse();
});

it('denies a user holding no role at all', function (): void {
    $user = User::factory()->create();

    expect(Gate::forUser($user)->allows('viewTelescope'))->toBeFalse()
        ->and(FoundationRole::Admin->value)->toBeString();
});

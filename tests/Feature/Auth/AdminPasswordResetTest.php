<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
 * The admin-provisioned half of password recovery: a main user can set a
 * member's password directly from the users module, without the member ever
 * receiving an email. The self-service flow is covered in PasswordResetTest.
 */

test('an admin can set a users password from the users module', function (): void {
    actingAsAdmin();

    $member = User::factory()->create(['password' => Hash::make('old-password')]);
    $member->assignRole(makePanelRole('editor', FoundationPanel::Admin, false, 1));

    $this->patch(route('admin.users.update', $member->uuid), [
        'name' => $member->name,
        'email' => $member->email,
        'password' => 'brand-New-password1',
        'role' => 'editor',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('brand-New-password1', $member->refresh()->password))->toBeTrue();
});

test('omitting the password leaves the existing one untouched', function (): void {
    actingAsAdmin();

    $member = User::factory()->create(['password' => Hash::make('old-password')]);
    $member->assignRole(makePanelRole('editor', FoundationPanel::Admin, false, 1));

    $this->patch(route('admin.users.update', $member->uuid), [
        'name' => 'Renamed',
        'email' => $member->email,
        'role' => 'editor',
    ])->assertSessionHasNoErrors();

    $member->refresh();

    expect($member->name)->toBe('Renamed')
        ->and(Hash::check('old-password', $member->password))->toBeTrue();
});

test('a password shorter than the minimum is rejected', function (): void {
    actingAsAdmin();

    $member = User::factory()->create(['password' => Hash::make('old-password')]);
    $member->assignRole(makePanelRole('editor', FoundationPanel::Admin, false, 1));

    $this->patch(route('admin.users.update', $member->uuid), [
        'name' => $member->name,
        'email' => $member->email,
        'password' => 'short',
        'role' => 'editor',
    ])->assertSessionHasErrors('password');

    expect(Hash::check('old-password', $member->refresh()->password))->toBeTrue();
});

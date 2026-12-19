<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;

use function Pest\Laravel\post;

// A soft-deleted user keeps their address, and the `unique` rule queries the
// table rather than the model, so it sees them — while the users index does not.
// The constraint is correct (the address is part of an employment record); what
// was wrong is that the operator could not tell which kind of collision it was.

beforeEach(function (): void {
    actingAsAdmin();
    makePanelRole('admin-member', FoundationPanel::Admin, false, 10);
});

it('explains that the address is held by a deleted account', function (): void {
    $departed = User::factory()->create(['email' => 'jordan@example.com']);
    $departed->delete();

    post(route('admin.users.store'), [
        'name' => 'Jordan (rehire)',
        'email' => 'jordan@example.com',
        'password' => 'Str0ng-Password!',
        'role' => 'admin-member',
    ])->assertSessionHasErrors([
        'email' => 'That address belongs to a deleted account. Erase that account with `app:erase-user` to release the address, or use a different one.',
    ]);
});

it('keeps the ordinary message for a live collision', function (): void {
    User::factory()->create(['email' => 'live@example.com']);

    post(route('admin.users.store'), [
        'name' => 'Someone Else',
        'email' => 'live@example.com',
        'password' => 'Str0ng-Password!',
        'role' => 'admin-member',
    ])->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))
        ->not->toContain('deleted account');
});

it('releases the address once the account is erased', function (): void {
    $departed = User::factory()->create(['email' => 'jordan@example.com']);
    $departed->delete();

    // The documented escape hatch has to actually work, or the message sends the
    // operator somewhere that does not help them.
    $this->artisan('app:erase-user', ['user' => $departed->uuid, '--force' => true])
        ->assertSuccessful();

    post(route('admin.users.store'), [
        'name' => 'Jordan (rehire)',
        'email' => 'jordan@example.com',
        'password' => 'Str0ng-Password!',
        'role' => 'admin-member',
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'jordan@example.com')->exists())->toBeTrue();
});

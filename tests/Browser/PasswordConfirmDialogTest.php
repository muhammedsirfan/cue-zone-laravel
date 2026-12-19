<?php

declare(strict_types=1);

use App\Models\Role;

/** Signs in (which leaves the confirmation stale) and fills the create-role form. */
function staleRoleForm(string $name): mixed
{
    signInBrowser(browserAdmin());

    return visit('/admin/roles/create')
        ->assertSee('Role Name')
        ->fill('name', $name);
}

it('asks for the password on a stale write, rejects a wrong one, then saves exactly once', function (): void {
    $page = staleRoleForm('Dialog Role');

    $page->press('Submit')
        ->assertSee('Confirm your password')
        ->fill('#confirm-password-dialog', 'definitely-wrong')
        ->press('Confirm and continue')
        ->assertSee('The provided password is incorrect.')
        ->assertSee('Confirm your password')
        ->assertDontSee('Something went wrong');

    expect(Role::query()->where('name', 'Dialog Role')->count())->toBe(0);

    $page->fill('#confirm-password-dialog', 'password')
        ->press('Confirm and continue')
        ->assertPathIs('/admin/roles')
        ->assertSee('Role created successfully.')
        ->assertDontSee('Confirm your password')
        ->assertDontSee('Something went wrong')
        ->assertNoJavaScriptErrors();

    expect(Role::query()->where('name', 'Dialog Role')->count())->toBe(1);
});

it('does not ask again while the confirmation is fresh', function (): void {
    $page = staleRoleForm('First Role');

    $page->press('Submit')
        ->fill('#confirm-password-dialog', 'password')
        ->press('Confirm and continue')
        ->assertPathIs('/admin/roles')
        ->assertSee('Role created successfully.');

    $page = visit('/admin/roles/create')
        ->fill('name', 'Second Role')
        ->press('Submit')
        ->assertPathIs('/admin/roles')
        ->assertDontSee('Confirm your password')
        ->assertNoJavaScriptErrors();

    expect(Role::query()->whereIn('name', ['First Role', 'Second Role'])->count())->toBe(2);
});

it('saves nothing when the dialog is cancelled', function (): void {
    $page = staleRoleForm('Cancelled Role');

    $page->press('Submit')
        ->assertSee('Confirm your password')
        ->press('Cancel')
        ->assertDontSee('Confirm your password')
        ->assertDontSee('Something went wrong')
        ->assertPathIs('/admin/roles/create')
        ->assertNoJavaScriptErrors();

    expect(Role::query()->where('name', 'Cancelled Role')->count())->toBe(0);
});

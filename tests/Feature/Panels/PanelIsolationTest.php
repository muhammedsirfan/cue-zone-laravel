<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Enums\FoundationRole;
use App\Http\Middleware\EnsurePanelAccess;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Panel isolation end-to-end can only be exercised with two panels, and the
// foundation ships one — ProjectPanel is stubbed out by `foundation:init`. So
// the only end-to-end coverage lives in Feature/Demo, which `--exclude-group=demo`
// skips and which init deletes.
//
// These cover the MECHANISM foundation-side, so a project that adds its second
// panel inherits a guard rather than nothing.

/** Run the middleware for a panel name and report whether it allowed the request. */
function panelAllows(?User $user, string $panel): bool
{
    $request = Request::create('/admin/anything');
    $request->setUserResolver(fn (): ?User => $user);

    try {
        new EnsurePanelAccess()->handle($request, fn (): Response => new Response('ok'), $panel);

        return true;
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) {
        expect($e->getStatusCode())->toBe(403);

        return false;
    }
}

it('admits a user of the named panel', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin-member', FoundationPanel::Admin, false, 10));

    expect(panelAllows($user->fresh(), 'admin'))->toBeTrue();
});

it('refuses a user of a different panel', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('admin-member', FoundationPanel::Admin, false, 10));

    // The hard boundary: an overlapping permission must not open another panel.
    expect(panelAllows($user->fresh(), 'staff'))->toBeFalse();
});

it('refuses a user with no panel at all', function (): void {
    // Fail closed. A user whose role carries an unrecognised panel resolves to
    // null, and null must not match every panel.
    expect(panelAllows(User::factory()->create(), 'admin'))->toBeFalse();
});

it('refuses a guest', function (): void {
    expect(panelAllows(null, 'admin'))->toBeFalse();
});

it('admits the super-admin to any panel', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(makePanelRole(FoundationRole::Admin->value, FoundationPanel::Admin, true));

    expect(panelAllows($admin->fresh(), 'staff'))->toBeTrue();
});

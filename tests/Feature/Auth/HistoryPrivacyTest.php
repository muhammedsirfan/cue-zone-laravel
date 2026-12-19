<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use Inertia\Support\SessionKey;

/**
 * Panel pages carry user PII, role assignments and impersonation state in their
 * props. Inertia keeps those props in browser history state, so they have to be
 * encrypted at rest and dropped when the session they belong to ends.
 */
test('pages encrypt their history state', function (): void {
    actingAsAdmin();

    $page = $this->get(route('admin.dashboard'))->viewData('page');

    expect($page)->toHaveKey('encryptHistory')
        ->and($page['encryptHistory'])->toBeTrue();
});

test('logging out clears the cached history', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

    // Consumed by the next Inertia response, which tells the client to wipe the
    // history entries belonging to the session that just ended.
    expect(session(SessionKey::CLEAR_HISTORY))->toBeTrue();
});

test('leaving an impersonation session clears the cached history', function (): void {
    $admin = actingAsAdmin();

    // A lower-ranked user in the same panel, so the admin may impersonate them.
    $target = User::factory()->create();
    $target->assignRole(makePanelRole('member', FoundationPanel::Admin, level: 1));

    $this->post(route('impersonate.start', $target))->assertRedirect();
    $this->post(route('impersonate.leave'))->assertRedirect();

    expect(session(SessionKey::CLEAR_HISTORY))->toBeTrue();

    expect($admin->fresh()->isImpersonated())->toBeFalse();
});

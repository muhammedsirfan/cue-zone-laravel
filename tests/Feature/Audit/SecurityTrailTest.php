<?php

declare(strict_types=1);

use App\Enums\FoundationPanel;
use App\Models\User;
use OwenIt\Auditing\Models\Audit;

/**
 * The security trail: privilege grants, impersonation and authentication. None
 * of these are attribute changes, so none of them were recorded before.
 */
function latestAuditFor(string $event): ?Audit
{
    return Audit::query()->where('event', $event)->latest('id')->first();
}

it('records a role grant', function (): void {
    $role = makePanelRole('operator', FoundationPanel::Admin, true, 50);
    $user = User::factory()->create();

    $user->assignRole($role);

    $audit = latestAuditFor('roles.granted');

    expect($audit)->not->toBeNull()
        ->and($audit->new_values['names'])->toContain('operator')
        ->and($audit->auditable_id)->toBe($user->id);
});

it('records a role revocation', function (): void {
    $role = makePanelRole('operator', FoundationPanel::Admin, true, 50);
    $user = User::factory()->create();
    $user->assignRole($role);

    $user->removeRole($role);

    expect(latestAuditFor('roles.revoked'))->not->toBeNull();
});

it('records a permission grant to a role', function (): void {
    $role = makePanelRole('cashier', FoundationPanel::Admin, false, 10);

    $role->revokePermissionTo('read.devices');
    $role->givePermissionTo('read.devices');

    $audit = latestAuditFor('permissions.granted');

    expect($audit)->not->toBeNull()
        ->and($audit->new_values['names'])->toContain('read.devices');
});

it('records the start and end of an impersonation session', function (): void {
    $actor = actingAsAdmin();

    $target = User::factory()->create();
    $target->assignRole(makePanelRole('operator', FoundationPanel::Admin, true, 50));

    $this->post(route('impersonate.start', $target));

    $started = latestAuditFor('impersonation.started');

    expect($started)->not->toBeNull()
        ->and($started->user_id)->toBe($actor->id)
        ->and($started->auditable_id)->toBe($target->id)
        ->and($started->new_values['impersonated_name'])->toBe($target->name);

    $this->post(route('impersonate.leave'));

    expect(latestAuditFor('impersonation.stopped'))->not->toBeNull();
});

it('attributes a change made while impersonating to the impersonator', function (): void {
    $actor = actingAsAdmin();

    $target = User::factory()->create();
    $target->assignRole(makePanelRole('operator', FoundationPanel::Admin, true, 50));

    $this->post(route('impersonate.start', $target));

    $subject = User::factory()->create();
    $subject->update(['name' => 'Made While Impersonating']);

    $audit = Audit::query()
        ->where('auditable_type', User::class)
        ->where('auditable_id', $subject->id)
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        // The real actor, not the account they were standing in for.
        ->and($audit->user_id)->toBe($actor->id)
        ->and($audit->tags)->toContain('impersonating:'.$target->id);
});

it('records login, logout and failed attempts', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('operator', FoundationPanel::Admin, true, 50));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    expect(latestAuditFor('auth.login'))->not->toBeNull();

    $this->post(route('logout'));
    expect(latestAuditFor('auth.logout'))->not->toBeNull();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);

    $failed = latestAuditFor('auth.failed');

    expect($failed)->not->toBeNull()
        ->and($failed->new_values['email'])->toBe($user->email);
});

it('never records the attempted password on a failed login', function (): void {
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('operator', FoundationPanel::Admin, true, 50));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'super-secret-guess']);

    expect(json_encode(Audit::query()->get()->toArray()))->not->toContain('super-secret-guess');
});

it('records only the command name for console audits, never its arguments', function (): void {
    request()->server->set('argv', ['artisan', 'user:create', '--password=super-secret-argument']);

    $role = makePanelRole('operator', FoundationPanel::Admin, true, 50);
    User::factory()->create()->assignRole($role);

    $audit = latestAuditFor('roles.granted');

    expect($audit->url)->toBe('artisan user:create')
        ->and($audit->url)->not->toContain('super-secret-argument');
});

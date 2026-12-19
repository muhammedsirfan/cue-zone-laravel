<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserDataExporter;
use OwenIt\Auditing\Models\Audit;

// The audit trail is the richest body of data the app holds about a staff member,
// and the employee notice promises "everything we hold". It is also the one source
// where a naive export would hand someone a colleague's data.

/** An audit row where $causer acted on $about. */
function auditRow(User $causer, User $about, array $newValues): Audit
{
    return Audit::query()->create([
        'user_type' => $causer->getMorphClass(),
        'user_id' => $causer->id,
        'event' => 'updated',
        'auditable_type' => $about->getMorphClass(),
        'auditable_id' => $about->id,
        'old_values' => [],
        'new_values' => $newValues,
        'url' => 'https://app.test/admin/users',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
    ]);
}

it('includes the audit trail in an access response', function (): void {
    $user = User::factory()->create();
    auditRow($user, $user, ['name' => 'New Name']);

    $export = app(UserDataExporter::class)->toArray($user);

    // Creating the account is itself audited, so the trail legitimately holds
    // more than the row this test wrote.
    $rows = collect($export['data']['audit_log']);
    $updated = $rows->firstWhere('new_values.name', 'New Name');

    expect($export['data'])->toHaveKey('audit_log')
        ->and($rows->count())->toBeGreaterThanOrEqual(1)
        ->and($updated)->not->toBeNull()
        ->and($updated['about_you'])->toBeTrue();
});

it('withholds the diff when the record belongs to someone else', function (): void {
    $actor = User::factory()->create();
    $colleague = User::factory()->create();

    auditRow($actor, $colleague, ['email' => 'colleague-private@example.com']);

    $json = json_encode(app(UserDataExporter::class)->toArray($actor));

    // The actor learns that they made a change and when — not what the
    // colleague's data was.
    expect($json)->toContain('values_withheld')
        ->not->toContain('colleague-private@example.com');
});

it('does not leak a third partys audit row into their access response', function (): void {
    $actor = User::factory()->create();
    $colleague = User::factory()->create();

    auditRow($actor, $colleague, ['name' => 'Colleague']);

    $unrelated = User::factory()->create();
    $export = app(UserDataExporter::class)->toArray($unrelated);

    // Only their own account-creation row; nothing about the pair above.
    $subjects = collect($export['data']['audit_log'])->pluck('about_you')->unique();

    expect($subjects->all())->toBe([true])
        ->and(json_encode($export))->not->toContain($colleague->email)
        ->and(json_encode($export))->not->toContain($actor->email);
});

it('does not leak a colleagues address through the url of a withheld row', function (): void {
    $actor = User::factory()->create();
    $colleague = User::factory()->create(['email' => 'colleague@example.com']);

    // The admin found the colleague by searching for their address, so the
    // address is in the query string of every audited action that followed.
    $audit = auditRow($actor, $colleague, ['name' => 'Colleague']);
    $audit->forceFill(['url' => 'https://app.test/admin/users?filter[search]=colleague@example.com'])->save();

    $json = json_encode(app(UserDataExporter::class)->toArray($actor));

    expect($json)->not->toContain('colleague@example.com');
});

it('withholds the acting admins ip and browser from the subjects export', function (): void {
    $admin = User::factory()->create();
    $subject = User::factory()->create();

    // An admin disabled the subject while searching for a THIRD person. The IP,
    // browser and search term are all the admin's or the third party's.
    $audit = auditRow($admin, $subject, ['status' => 0]);
    $audit->forceFill(['url' => 'https://app.test/admin/users?filter[search]=carol@example.com'])->save();

    $export = app(UserDataExporter::class)->toArray($subject);
    $row = collect($export['data']['audit_log'])->firstWhere('event', 'updated');

    expect($row['about_you'])->toBeTrue()
        ->and($row['you_did_this'])->toBeFalse()
        ->and($row['ip_address'])->toBeNull()
        ->and($row['user_agent'])->toBeNull()
        ->and(json_encode($export))->not->toContain('carol@example.com');
});

it('still gives the subject their own ip and browser for actions they took', function (): void {
    $subject = User::factory()->create();

    auditRow($subject, $subject, ['name' => 'Renamed']);

    $export = app(UserDataExporter::class)->toArray($subject);
    $row = collect($export['data']['audit_log'])->firstWhere('event', 'updated');

    expect($row['you_did_this'])->toBeTrue()
        ->and($row['ip_address'])->toBe('203.0.113.9');
});

it('withholds the impersonating administrators identity from the subjects export', function (): void {
    $admin = User::factory()->create(['name' => 'Alice Administrator', 'email' => 'alice@example.com']);
    $subject = User::factory()->create();

    // The shape App\Listeners\LogImpersonation writes against the impersonated account.
    Audit::query()->create([
        'user_type' => $admin->getMorphClass(),
        'user_id' => $admin->id,
        'event' => 'impersonation.started',
        'auditable_type' => $subject->getMorphClass(),
        'auditable_id' => $subject->id,
        'old_values' => [],
        'new_values' => ['impersonator_name' => 'Alice Administrator', 'impersonator_email' => 'alice@example.com'],
        'url' => 'https://app.test/impersonate',
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
        'tags' => 'security',
    ]);

    $json = json_encode(app(UserDataExporter::class)->toArray($subject));

    expect($json)->not->toContain('Alice Administrator')
        ->not->toContain('alice@example.com')
        ->and($json)->toContain('impersonation.started');
});

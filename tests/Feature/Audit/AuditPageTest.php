<?php

declare(strict_types=1);

use App\Enums\FoundationEntity;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;
use OwenIt\Auditing\Models\Audit;

it('lets the super-admin open the audit log', function (): void {
    actingAsAdmin();

    $this->get(route('admin.audits.index'))->assertOk();
});

it('does not offer read.audits as a delegatable permission', function (): void {
    expect(App\Enums\PermissionEnum::delegatable())
        ->not->toContain(FoundationEntity::Audits->key(App\Enums\ActionEnum::Read));
});

it('exposes only the changed field names, never their values', function (): void {
    actingAsAdmin();

    // Any auditable model will do; users are audited and always present. The
    // name is distinctive so the assertions below can look for the VALUE that
    // was written, rather than for a string that never appears anywhere.
    $subject = User::factory()->create();
    $subject->update(['name' => 'Wilhelmina Ashgrove']);

    $response = $this->get(route('admin.audits.index'), [
        'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'admin/audits/index',
        'X-Inertia-Partial-Data' => 'audits',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ]);

    $response->assertOk();

    $rows = $response->json('props.audits.rows');

    $payload = json_encode($rows);

    expect($rows)->not->toBeEmpty()
        ->and($rows[0])->toHaveKey('changed_fields')
        // The names of what changed, never the values — and asserted against a
        // value this test actually wrote. The previous version looked for a
        // string that appears nowhere in the repository, so it could not fail.
        ->and($payload)->not->toContain('Wilhelmina Ashgrove')
        ->and($rows[0])->not->toHaveKey('old_values')
        ->and($rows[0])->not->toHaveKey('new_values');
});

it('prunes routine audits past the window but keeps security events longer', function (): void {
    config(['audit.retention.days' => 90, 'audit.retention.security_days' => 365]);
    $user = User::factory()->create();

    $routine = Audit::query()->create([
        'event' => 'updated', 'auditable_type' => User::class, 'auditable_id' => $user->id,
        'old_values' => [], 'new_values' => ['name' => 'x'], 'tags' => null,
    ]);
    $security = Audit::query()->create([
        'event' => 'roles.granted', 'auditable_type' => User::class, 'auditable_id' => $user->id,
        'old_values' => [], 'new_values' => ['names' => ['staff']], 'tags' => 'security',
    ]);

    // Both older than the routine window, neither older than the security one.
    Audit::query()->whereKey([$routine->id, $security->id])->update(['created_at' => now()->subDays(120)]);

    $this->artisan('audits:prune')->assertSuccessful();

    expect(Audit::query()->find($routine->id))->toBeNull()
        ->and(Audit::query()->find($security->id))->not->toBeNull();
});

it('streams an audits csv with a header row and the created rows', function (): void {
    actingAsAdmin();
    $subject = User::factory()->create();

    Audit::query()->create([
        'event' => 'exported_alpha', 'auditable_type' => User::class, 'auditable_id' => $subject->id,
        'old_values' => [], 'new_values' => [], 'tags' => null,
    ]);
    Audit::query()->create([
        'event' => 'exported_beta', 'auditable_type' => User::class, 'auditable_id' => $subject->id,
        'old_values' => [], 'new_values' => [], 'tags' => null,
    ]);

    $response = $this->get(route('admin.audits.export'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", mb_trim($csv))));

    expect($lines[0])->toContain('Event')
        ->and($csv)->toContain('exported_alpha')
        ->and($csv)->toContain('exported_beta');
});

it('narrows the audits export by the filter query params', function (): void {
    actingAsAdmin();
    $subject = User::factory()->create();

    Audit::query()->create([
        'event' => 'keep_event', 'auditable_type' => User::class, 'auditable_id' => $subject->id,
        'old_values' => [], 'new_values' => [], 'tags' => null,
    ]);
    Audit::query()->create([
        'event' => 'drop_event', 'auditable_type' => User::class, 'auditable_id' => $subject->id,
        'old_values' => [], 'new_values' => [], 'tags' => null,
    ]);

    $csv = $this->get(route('admin.audits.export', ['filter' => ['event' => 'keep_event']]))
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain('keep_event')
        ->and($csv)->not->toContain('drop_event');
});

it('downloads an audits xlsx workbook when format=xlsx', function (): void {
    Excel::fake();
    actingAsAdmin();

    $this->get(route('admin.audits.export', ['format' => 'xlsx']))->assertOk();

    Excel::assertDownloaded('audits.xlsx');
});

it('blocks the audits export without read.audits', function (): void {
    $this->actingAs(adminUserWith(['access.dashboard']));

    $this->get(route('admin.audits.export'))->assertForbidden();
});

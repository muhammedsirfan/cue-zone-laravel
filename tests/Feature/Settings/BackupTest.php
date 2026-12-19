<?php

declare(strict_types=1);

use App\Enums\PermissionEnum;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\RunBackupJob;
use App\Models\BackupSetting;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\putJson;

/**
 * A user with the full admin role (every permission).
 */
function backupAdmin(): User
{
    foreach (PermissionEnum::all() as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate('admin', 'web');
    $role->syncPermissions(PermissionEnum::all());
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return tap(User::factory()->create())->assignRole($role);
}

/**
 * A user with no permissions at all.
 */
function backupGuestUser(): User
{
    return User::factory()->create();
}

/**
 * The disk + folder spatie/laravel-backup writes archives to.
 */
function backupFolder(): string
{
    return config('backup.backup.name');
}

/**
 * Fetch the deferred `backups` prop off the settings page.
 *
 * @return array{items: array<int, mixed>, health: array<string, mixed>}
 */
function backupsProp(): array
{
    $version = app(HandleInertiaRequests::class)->version(request());

    return get(route('backups.edit'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'settings/backups',
        'X-Inertia-Partial-Data' => 'backups',
    ])->json('props.backups');
}

it('renders the backups settings page', function (): void {
    actingAs(backupAdmin());

    get(route('backups.edit'))->assertOk();
});

it('forbids viewing backups without permission', function (): void {
    actingAs(backupGuestUser());

    get(route('backups.edit'))->assertForbidden();
});

it('persists the backup schedule', function (): void {
    actingAs(backupAdmin());

    put(route('backups.schedule.update'), [
        'enabled' => true,
        'frequency' => 'weekly',
        'time' => '03:30',
        'day_of_week' => 2,
        'day_of_month' => null,
        'keep_days' => 14,
    ])->assertRedirect();

    $this->assertDatabaseHas('backup_settings', [
        'enabled' => true,
        'frequency' => 'weekly',
        'time' => '03:30',
        'day_of_week' => 2,
        'keep_days' => 14,
    ]);
});

it('validates the schedule time format', function (): void {
    actingAs(backupAdmin());

    put(route('backups.schedule.update'), [
        'enabled' => true,
        'frequency' => 'daily',
        'time' => 'not-a-time',
        'keep_days' => 7,
    ])->assertSessionHasErrors('time');
});

it('queues an on-demand backup', function (): void {
    Bus::fake();
    actingAs(backupAdmin());

    post(route('backups.run'))->assertRedirect();

    Bus::assertDispatched(RunBackupJob::class);
});

it('forbids running a backup without permission', function (): void {
    Bus::fake();
    actingAs(backupGuestUser());

    post(route('backups.run'))->assertForbidden();

    Bus::assertNotDispatched(RunBackupJob::class);
});

it('lists stored backups from the disk', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put(backupFolder().'/2026-01-02-03-04-05.zip', 'archive');

    actingAs(backupAdmin());

    $backups = backupsProp();

    expect($backups['items'])->toHaveCount(1)
        ->and($backups['health']['count'])->toBe(1)
        ->and($backups['health']['healthy'])->toBeTrue();
});

it('downloads a stored backup', function (): void {
    Storage::fake('local');
    $path = backupFolder().'/2026-01-02-03-04-05.zip';
    Storage::disk('local')->put($path, 'archive');

    actingAs(backupAdmin());

    get(route('backups.download', ['path' => $path]))->assertOk();
});

it('deletes a stored backup', function (): void {
    Storage::fake('local');
    $path = backupFolder().'/2026-01-02-03-04-05.zip';
    Storage::disk('local')->put($path, 'archive');

    actingAs(backupAdmin());

    delete(route('backups.destroy'), ['path' => $path])->assertRedirect();

    Storage::disk('local')->assertMissing($path);
});

it('forbids deleting a backup without permission', function (): void {
    Storage::fake('local');
    $path = backupFolder().'/2026-01-02-03-04-05.zip';
    Storage::disk('local')->put($path, 'archive');

    actingAs(backupGuestUser());

    delete(route('backups.destroy'), ['path' => $path])->assertForbidden();

    Storage::disk('local')->assertExists($path);
});

it('does not write a settings row just by booting the application', function (): void {
    // FoundationServiceProvider and routes/console.php both read the backup settings at
    // boot. They used to call `current()`, a firstOrCreate, so simply running an
    // artisan command inserted a settings row and an audit entry for it —
    // outside any test transaction, and on first boot in production. Booting
    // must stay read-only.
    expect(BackupSetting::query()->count())->toBe(0)
        ->and(OwenIt\Auditing\Models\Audit::query()->count())->toBe(0);
});

it('refuses a traversal path on download', function (): void {
    actingAsAdmin();

    // findBackup() enumerates real backups and compares paths for equality, so
    // a crafted path matches nothing. This is the regression guard for that.
    foreach (['../../.env', '/etc/passwd', '../../../storage/app/private/secret.json'] as $path) {
        $this->get(route('backups.download', ['path' => $path]))->assertNotFound();
    }
});

it('validates the schedule live through Precognition', function (): void {
    actingAs(backupAdmin());

    putJson(route('backups.schedule.update'), [
        'enabled' => true,
        'frequency' => 'daily',
        'time' => 'not-a-time',
        'keep_days' => 7,
    ], ['Precognition' => 'true'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('time');

    $this->assertDatabaseMissing('backup_settings', ['time' => 'not-a-time']);
});

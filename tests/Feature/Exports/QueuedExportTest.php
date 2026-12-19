<?php

declare(strict_types=1);

use App\Enums\ActionEnum;
use App\Enums\ExportStatus;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Enums\ProjectPanel;
use App\Jobs\RunQueuedExport;
use App\Models\DataExport;
use App\Models\User;
use App\Notifications\ExportReady;
use App\Support\Exports\Definitions\AuditsExport;
use App\Support\Exports\Definitions\UsersExport;
use App\Support\Exports\QueuedExports;
use App\Support\Notifications\Channels\InboxBroadcastChannel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Models\Audit;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(fn () => Storage::fake('local'));

/** Queue an export as `$user` and run its job in-process. */
function runExport(User $user, string $key = 'users', string $format = 'csv', array $filters = []): DataExport
{
    $export = DataExport::factory()->create([
        'user_id' => $user->id,
        'key' => $key,
        'format' => $format,
        'filters' => ['filter' => $filters, 'sort' => null],
    ]);

    new RunQueuedExport($export->id)->handle();

    return $export->refresh();
}

it('queues an export on the long queue once the table is over the threshold', function (): void {
    Queue::fake();
    config(['exports.queue_threshold' => 0]);
    $admin = actingAsAdmin();

    $this->get(route('admin.audits.export', ['format' => 'xlsx', 'filter' => ['event' => 'created']]))
        ->assertRedirect(route('exports.index'));

    $export = DataExport::query()->firstOrFail();

    expect($export->user_id)->toBe($admin->id)
        ->and($export->key)->toBe('audits')
        ->and($export->format)->toBe('xlsx')
        ->and($export->status)->toBe(ExportStatus::Queued)
        ->and($export->filters['filter'])->toBe(['event' => 'created']);

    Queue::assertPushedOn(config('queue.long_queue'), RunQueuedExport::class);
    expect(Audit::query()->where('event', 'audits.export_requested')->exists())->toBeTrue();
});

it('streams a small export without queueing anything', function (): void {
    Queue::fake();
    actingAsAdmin();

    $this->get(route('admin.audits.export'))->assertOk();

    expect(DataExport::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('queues on request from the table menu', function (): void {
    Queue::fake();
    actingAsAdmin();

    $this->post(route('exports.store'), ['key' => 'audits', 'format' => 'csv', 'query' => 'filter[event]=created&sort=-created_at'])
        ->assertRedirect();

    expect(DataExport::query()->firstOrFail()->filters)->toEqual(['filter' => ['event' => 'created'], 'sort' => '-created_at']);
});

it('refuses to queue an unknown table, format or a table the user may not read', function (): void {
    Queue::fake();
    $plain = User::factory()->create();

    $this->actingAs($plain)->post(route('exports.store'), ['key' => 'nope', 'format' => 'csv'])->assertSessionHasErrors('key');
    $this->actingAs($plain)->post(route('exports.store'), ['key' => 'audits', 'format' => 'exe'])->assertSessionHasErrors('format');
    $this->actingAs($plain)->post(route('exports.store'), ['key' => 'audits', 'format' => 'csv'])->assertForbidden();

    expect(DataExport::query()->count())->toBe(0);
});

it('rejects a filter the table does not allow before anything is queued', function (): void {
    Queue::fake();
    actingAsAdmin();

    $this->post(route('exports.store'), ['key' => 'audits', 'format' => 'csv', 'query' => 'filter[password]=x'])->assertStatus(400);

    expect(DataExport::query()->count())->toBe(0);
});

it('caps open exports per user and stops counting a stale run', function (): void {
    Queue::fake();
    $admin = actingAsAdmin();
    config(['exports.max_open' => 3]);
    $exports = app(QueuedExports::class);
    $definition = new AuditsExport();

    $made = collect(range(1, 4))->map(fn () => $exports->queue($admin, $definition, 'csv', [], null));

    expect($made->filter()->count())->toBe(3)
        ->and($made->last())->toBeNull();

    // A run that has not moved for two hours no longer holds a slot.
    DataExport::query()->update(['updated_at' => now()->subHours(3)]);

    expect($exports->queue($admin, $definition, 'csv', [], null))->toBeInstanceOf(DataExport::class);

    // The cap is per user.
    expect($exports->queue(User::factory()->create(), $definition, 'csv', [], null))->toBeInstanceOf(DataExport::class);
});

it('tells the user the cap was hit instead of queueing a fourth', function (): void {
    Queue::fake();
    $admin = actingAsAdmin();
    DataExport::factory()->count(3)->create(['user_id' => $admin->id]);

    $this->post(route('exports.store'), ['key' => 'audits', 'format' => 'csv'])->assertRedirect();

    expect(DataExport::query()->count())->toBe(3);
});

it('builds a csv with a BOM, ready status, expiry and an in-app and mail notice', function (): void {
    Notification::fake();
    $admin = actingAsAdmin();
    User::factory()->create(['name' => 'Plain Person']);

    $export = runExport($admin);

    expect($export->status)->toBe(ExportStatus::Ready)
        ->and($export->rows)->toBeGreaterThanOrEqual(1)
        ->and($export->expires_at->isFuture())->toBeTrue()
        ->and($export->path)->toBe("data-exports/{$export->uuid}.csv");

    $csv = Storage::disk('local')->get($export->path);

    expect($csv)->toStartWith("\xEF\xBB\xBFName,Email,Role,Status,Created\n")
        ->and($csv)->toContain('Plain Person');

    Notification::assertSentTo($admin, ExportReady::class, fn (ExportReady $notification): bool => $notification->via($admin) === ['database', InboxBroadcastChannel::class, 'mail']
        && $notification->toArray($admin)['link'] === route('exports.index')
        && $notification->toMail($admin)->actionUrl === route('exports.index')
        && $notification->export->is($export));

    $audit = Audit::query()->where('event', 'users.exported')->latest('id')->firstOrFail();
    expect($audit->user_id)->toBe($admin->id)
        ->and($audit->new_values['rows'])->toBe($export->rows)
        ->and($audit->new_values['queued'])->toBeTrue();
});

it('neutralises formula cells in a queued csv', function (): void {
    $admin = actingAsAdmin();
    User::factory()->create(['name' => '=HYPERLINK("https://evil.test","Open")', 'email' => '-evil@example.com']);
    User::factory()->create(['name' => '+1+1']);
    User::factory()->create(['name' => '@SUM(A1)']);

    $csv = Storage::disk('local')->get(runExport($admin)->path);

    expect($csv)->toContain("'=HYPERLINK")
        ->and($csv)->toContain("'-evil@example.com")
        ->and($csv)->toContain("'+1+1")
        ->and($csv)->toContain("'@SUM(A1)")
        ->and($csv)->not->toMatch('/(^|,|")=HYPERLINK/m');
});

it('neutralises formula cells in a queued xlsx', function (): void {
    $admin = actingAsAdmin();
    User::factory()->create(['name' => '=cmd|\'/c calc\'!A0']);

    $export = runExport($admin, 'users', 'xlsx');
    $sheet = IOFactory::load(Storage::disk('local')->path($export->path))->getActiveSheet();
    $names = collect($sheet->toArray())->pluck(0)->all();

    expect($names)->toContain("'=cmd|'/c calc'!A0")
        ->and($names)->not->toContain("=cmd|'/c calc'!A0");
});

it('applies the stored filters', function (): void {
    $admin = actingAsAdmin();
    User::factory()->create(['name' => 'Findable Person']);
    User::factory()->create(['name' => 'Other Person']);

    $csv = Storage::disk('local')->get(runExport($admin, 'users', 'csv', ['name' => 'Findable'])->path);

    expect($csv)->toContain('Findable Person')->not->toContain('Other Person');
});

it('writes dates in the display time zone', function (): void {
    config(['app.display_timezone' => 'Asia/Kolkata']);
    $admin = actingAsAdmin();
    User::factory()->create();

    $csv = Storage::disk('local')->get(runExport($admin, 'users')->path);

    expect($csv)->toContain('+05:30');
});

it('does not export users the viewer could not see on screen', function (): void {
    $admin = actingAsAdmin();

    // The built-in admin role is never listed; the export must agree.
    $csv = Storage::disk('local')->get(runExport($admin)->path);

    expect($csv)->not->toContain($admin->email);
});

it('fails the export and writes nothing when the permission is gone by the time it runs', function (): void {
    Notification::fake();
    $plain = User::factory()->create();

    $export = runExport($plain, 'audits');

    expect($export->status)->toBe(ExportStatus::Failed)
        ->and($export->path)->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    Notification::assertNothingSent();
});

it('refuses a panel-only table to a user outside that panel even when their role holds the permission', function (): void {
    Queue::fake();
    Notification::fake();
    $staff = User::factory()->create();
    $staff->assignRole(makePanelRole('helper', ProjectPanel::Vendor, false, 1));

    expect($staff->can(FoundationEntity::Audits->key(ActionEnum::Read)))->toBeTrue();

    $this->actingAs($staff)->post(route('exports.store'), ['key' => 'audits', 'format' => 'csv'])->assertForbidden();

    expect(runExport($staff, 'audits')->status)->toBe(ExportStatus::Failed);

    $ready = DataExport::factory()->ready()->create(['user_id' => $staff->id, 'key' => 'audits']);
    $ready->forceFill(['path' => "data-exports/{$ready->uuid}.csv"])->save();
    Storage::disk('local')->put($ready->path, 'x');

    $this->get(route('exports.download', $ready->uuid))->assertForbidden();
    Queue::assertNothingPushed();
});

it('refuses a main-user-only table to a sub-user of an allowed panel', function (): void {
    Queue::fake();
    $sub = User::factory()->create();
    $sub->assignRole(makePanelRole('helper', FoundationPanel::Admin, false, 1));

    expect($sub->can(FoundationEntity::Users->key(ActionEnum::Read)))->toBeTrue();

    $this->actingAs($sub)->post(route('exports.store'), ['key' => 'users', 'format' => 'csv'])->assertForbidden();
    expect(runExport($sub, 'users')->status)->toBe(ExportStatus::Failed);
});

it('declares the panels of the shipped definitions', function (): void {
    expect((new AuditsExport)->panels())->toBe([FoundationPanel::Admin])
        ->and((new UsersExport)->mainUserOnly())->toBeTrue();
});

it('does nothing for an export erased while it waited, and never re-runs a finished one', function (): void {
    Notification::fake();
    $admin = actingAsAdmin();

    new RunQueuedExport(999_999)->handle();

    $export = runExport($admin);
    $path = $export->path;
    new RunQueuedExport($export->id)->handle();

    Notification::assertSentToTimes($admin, ExportReady::class, 1);
    expect($export->refresh()->path)->toBe($path);
});

it('deletes the file and sends nothing when the export is erased mid-build', function (): void {
    Notification::fake();
    $admin = actingAsAdmin();
    $export = DataExport::factory()->create(['user_id' => $admin->id, 'key' => 'users', 'format' => 'csv']);

    DB::listen(function (QueryExecuted $query) use ($export): void {
        if (str_starts_with($query->sql, 'update `data_exports` set `status`') && in_array('running', $query->bindings, true)) {
            DataExport::query()->whereKey($export->id)->delete();
        }
    });

    new RunQueuedExport($export->id)->handle();

    expect(DataExport::query()->find($export->id))->toBeNull();
    Storage::disk('local')->assertMissing(QueuedExports::pathFor($export));
    Notification::assertNothingSent();
});

it('does not start a run that an erasure already failed', function (): void {
    $admin = actingAsAdmin();
    $export = DataExport::factory()->create(['user_id' => $admin->id, 'key' => 'users', 'format' => 'csv']);

    DB::listen(function (QueryExecuted $query) use ($export): void {
        if (str_starts_with($query->sql, 'select') && str_contains($query->sql, '`users`') && DataExport::query()->whereKey($export->id)->value('status') === ExportStatus::Queued) {
            DataExport::query()->whereKey($export->id)->update(['status' => ExportStatus::Failed]);
        }
    });

    new RunQueuedExport($export->id)->handle();

    expect($export->refresh()->status)->toBe(ExportStatus::Failed)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('marks a crashed run failed', function (): void {
    $admin = actingAsAdmin();
    $export = DataExport::factory()->create(['user_id' => $admin->id, 'status' => ExportStatus::Running]);

    new RunQueuedExport($export->id)->failed(new RuntimeException('killed'));

    expect($export->refresh()->status)->toBe(ExportStatus::Failed);
});

it('prunes expired and abandoned exports together with their files', function (): void {
    $user = User::factory()->create();
    $expired = DataExport::factory()->ready()->create(['user_id' => $user->id, 'path' => 'data-exports/a.csv', 'expires_at' => now()->subMinute()]);
    $old = DataExport::factory()->create(['user_id' => $user->id, 'status' => ExportStatus::Failed, 'created_at' => now()->subDays(8)]);
    $live = DataExport::factory()->ready()->create(['user_id' => $user->id, 'path' => 'data-exports/b.csv']);
    Storage::disk('local')->put('data-exports/a.csv', 'x');
    Storage::disk('local')->put('data-exports/b.csv', 'y');

    $this->artisan('model:prune', ['--model' => [DataExport::class]])->assertSuccessful();

    expect(DataExport::query()->pluck('id')->all())->toBe([$live->id]);
    Storage::disk('local')->assertMissing('data-exports/a.csv');
    Storage::disk('local')->assertExists('data-exports/b.csv');
    expect($expired->exists)->toBeTrue();
    expect($old)->not->toBeNull();
});

it('schedules the prune', function (): void {
    $scheduled = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->contains(fn ($event): bool => str_contains($event->command, 'model:prune') && str_contains($event->command, 'DataExport'));

    expect($scheduled)->toBeTrue();
});

it('registers project definitions through the project config', function (): void {
    expect(QueuedExports::all()->keys()->all())->toBe(['audits', 'users'])
        ->and(QueuedExports::find('users'))->toBeInstanceOf(UsersExport::class)
        ->and(QueuedExports::find('nope'))->toBeNull();
});

it('applies the stored sort to the queued export', function (): void {
    $admin = actingAsAdmin();
    User::factory()->create(['name' => 'Aaa Sorted']);
    User::factory()->create(['name' => 'Zzz Sorted']);

    $export = DataExport::factory()->create([
        'user_id' => $admin->id,
        'key' => 'users',
        'format' => 'csv',
        'filters' => ['filter' => ['name' => 'Sorted'], 'sort' => '-name'],
    ]);
    new RunQueuedExport($export->id)->handle();

    $csv = Storage::disk('local')->get($export->refresh()->path);

    expect(mb_strpos($csv, 'Zzz Sorted'))->toBeLessThan(mb_strpos($csv, 'Aaa Sorted'));
});

it('rejects a sort the table does not allow before anything is queued', function (): void {
    Queue::fake();
    actingAsAdmin();

    $this->post(route('exports.store'), ['key' => 'users', 'format' => 'csv', 'query' => 'sort=password'])->assertStatus(400);

    expect(DataExport::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('fails an export whose user lost panel access between the request and the job', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    $user->assignRole(makePanelRole('helper', FoundationPanel::Admin, false, 1));
    $export = DataExport::factory()->create(['user_id' => $user->id, 'key' => 'audits', 'format' => 'csv']);

    $user->syncRoles([makePanelRole('helper-staff', ProjectPanel::Vendor, false, 1)]);
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    expect($user->refresh()->panel())->not->toBe(FoundationPanel::Admin);

    new RunQueuedExport($export->id)->handle();

    expect($export->refresh()->status)->toBe(ExportStatus::Failed)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    Notification::assertNothingSent();
});

it('announces a ready export live on the private channel of the requester only', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);
    $user = User::factory()->create();
    $export = DataExport::factory()->create(['user_id' => $user->id, 'key' => 'users', 'format' => 'csv']);

    $user->notify(new ExportReady($export));

    Event::assertDispatched(BroadcastNotificationCreated::class, function (BroadcastNotificationCreated $event) use ($user): bool {
        $channels = array_map(static fn ($channel): string => $channel->name, $event->broadcastOn());

        return $channels === ["private-App.Models.User.{$user->id}"]
            && $event->broadcastType() === 'InboxNotification'
            && $event->broadcastWith()['link'] === route('exports.index')
            && $event->broadcastWith()['id'] === $user->notifications()->sole()->id;
    });
});

it('never announces a ready export whose transaction rolled back', function (): void {
    Event::fake([BroadcastNotificationCreated::class]);
    $user = User::factory()->create();
    $export = DataExport::factory()->create(['user_id' => $user->id, 'key' => 'users', 'format' => 'csv']);

    try {
        DB::transaction(function () use ($user, $export): void {
            $user->notify(new ExportReady($export));

            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    Event::assertNotDispatched(BroadcastNotificationCreated::class);
    expect($user->notifications()->count())->toBe(0);
});

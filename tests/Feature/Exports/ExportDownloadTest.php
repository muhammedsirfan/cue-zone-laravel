<?php

declare(strict_types=1);

use App\Enums\ExportStatus;
use App\Models\DataExport;
use App\Models\User;
use App\Support\Exports\QueuedExports;
use App\Support\Privacy\UserEraser;
use Illuminate\Support\Facades\Storage;

// A finished export is a complete copy of what its requester could read. It is
// reachable by that person alone, while ready and unexpired, and only as long as
// they may still read the table; the file is chosen by the row, never the URL.

beforeEach(fn () => Storage::fake('local'));

/** A ready export with a file on disk. */
function readyExport(User $owner, array $attributes = []): DataExport
{
    $export = DataExport::factory()->ready()->create([...$attributes, 'user_id' => $owner->id]);
    $export->forceFill(['path' => "data-exports/{$export->uuid}.csv"])->save();
    Storage::disk('local')->put($export->path, "name\nsecret of {$owner->id}\n");

    return $export;
}

it('lets the owner download a ready export', function (): void {
    $admin = actingAsAdmin();
    $export = readyExport($admin);

    $response = $this->get(route('exports.download', $export->uuid))->assertOk();

    expect($response->streamedContent())->toBe("name\nsecret of {$admin->id}\n")
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('requires a signed-in user', function (): void {
    $export = readyExport(User::factory()->create());

    $this->get(route('exports.download', $export->uuid))->assertRedirect();
});

it('gives another user a 404, even an administrator', function (): void {
    $owner = User::factory()->create();
    $export = readyExport($owner);

    $this->actingAs(User::factory()->create())->get(route('exports.download', $export->uuid))->assertNotFound();

    actingAsAdmin();
    $this->get(route('exports.download', $export->uuid))->assertNotFound();
});

it('hides an export that is expired, failed, still queued or has no file', function (string $state): void {
    $admin = actingAsAdmin();
    $export = readyExport($admin);

    match ($state) {
        'expired' => $export->update(['expires_at' => now()->subSecond()]),
        'failed' => $export->update(['status' => ExportStatus::Failed]),
        'queued' => $export->update(['status' => ExportStatus::Queued]),
        'running' => $export->update(['status' => ExportStatus::Running]),
        'no path' => $export->update(['path' => null]),
        'file gone' => Storage::disk('local')->delete($export->path),
    };

    $this->get(route('exports.download', $export->uuid))->assertNotFound();
})->with(['expired', 'failed', 'queued', 'running', 'no path', 'file gone']);

it('closes a file already built once the owner may no longer read the table', function (): void {
    $plain = User::factory()->create();
    $export = readyExport($plain, ['key' => 'audits']);

    $this->actingAs($plain)->get(route('exports.download', $export->uuid))->assertForbidden();
});

it('404s a table nobody defines any more', function (): void {
    $admin = actingAsAdmin();
    $export = readyExport($admin, ['key' => 'removed_table']);

    $this->get(route('exports.download', $export->uuid))->assertNotFound();
});

it('never takes the path from the request', function (): void {
    $admin = actingAsAdmin();
    $export = readyExport($admin);
    Storage::disk('local')->put('elsewhere.csv', 'not yours');

    $response = $this->get(route('exports.download', $export->uuid).'?path=elsewhere.csv&file=../../.env&disk=public')->assertOk();

    expect($response->streamedContent())->toBe("name\nsecret of {$admin->id}\n");
});

it('refuses anything that is not a uuid in the URL', function (string $segment): void {
    actingAsAdmin();

    $this->get('/settings/exports/'.$segment)->assertNotFound();
})->with(['..%2F..%2F.env', '..', 'data-exports%2Fx', 'not-a-uuid', '1']);

it('does not serve a path tampered to point outside the exports', function (): void {
    $admin = actingAsAdmin();
    $export = readyExport($admin);
    // A corrupted row still resolves inside the disk root; the disk adapter rejects traversal.
    $export->forceFill(['path' => '../../.env'])->save();

    $this->get(route('exports.download', $export->uuid))->assertNotFound();
});

it('keeps an export made while impersonating away from the owner on their own', function (): void {
    $owner = User::factory()->create();
    $impersonator = User::factory()->create();
    $export = readyExport($owner, ['impersonator_id' => $impersonator->id]);
    $own = readyExport($owner);

    $this->actingAs($owner)->get(route('exports.download', $export->uuid))->assertNotFound();
    $this->actingAs($owner)->get(route('exports.download', $own->uuid))->assertForbidden();

    expect(DataExport::query()->visibleTo($owner, null)->pluck('id')->all())->toBe([$own->id])
        ->and(DataExport::query()->visibleTo($owner, $impersonator->id)->pluck('id')->sort()->values()->all())->toBe([$export->id, $own->id])
        ->and(DataExport::query()->visibleTo($owner, User::factory()->create()->id)->pluck('id')->all())->toBe([$own->id]);
});

it('lists only the callers own exports, with a download link only while it can be used', function (): void {
    $admin = actingAsAdmin();
    $mine = readyExport($admin);
    $expired = readyExport($admin, ['expires_at' => now()->subDay()]);
    readyExport(User::factory()->create());

    $response = $this->get(route('exports.index'), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ])->assertOk();

    $rows = collect($response->json('props.exports'))->keyBy('uuid');

    expect($rows->keys()->sort()->values()->all())->toBe(collect([$mine->uuid, $expired->uuid])->sort()->values()->all())
        ->and($rows[$mine->uuid]['download_url'])->toBe(route('exports.download', $mine->uuid))
        ->and($rows[$expired->uuid]['download_url'])->toBeNull()
        ->and(json_encode($rows->all()))->not->toContain('data-exports/');
});

it('removes an erased users export rows and files', function (): void {
    $leaving = User::factory()->create();
    $staying = User::factory()->create();
    $gone = readyExport($leaving);
    $kept = readyExport($staying);

    app(UserEraser::class)->erase($leaving);

    expect(DataExport::query()->pluck('id')->all())->toBe([$kept->id]);
    Storage::disk('local')->assertMissing("data-exports/{$gone->uuid}.csv");
    Storage::disk('local')->assertExists("data-exports/{$kept->uuid}.csv");
});

it('fails open exports and deletes their unrecorded files when the user is erased', function (): void {
    $leaving = User::factory()->create();
    $running = DataExport::factory()->create(['user_id' => $leaving->id, 'status' => ExportStatus::Running]);
    Storage::disk('local')->put(QueuedExports::pathFor($running), 'half-written');

    expect(DataExport::purgeExternalState($leaving))->toBe(0)
        ->and($running->refresh()->status)->toBe(ExportStatus::Failed);
    Storage::disk('local')->assertMissing(QueuedExports::pathFor($running));

    // The job's conditional finish now matches nothing, so it deletes its own file.
    $finished = DataExport::query()->whereKey($running->id)->where('status', ExportStatus::Running)->update(['status' => ExportStatus::Ready]);
    expect($finished)->toBe(0);
});

it('includes the export history, without paths, in an access response', function (): void {
    $user = User::factory()->create();
    readyExport($user);

    $data = app(App\Support\Privacy\UserDataExporter::class)->toArray($user)['data']['data_exports'];

    expect($data)->toHaveCount(1)
        ->and($data[0])->not->toHaveKeys(['path', 'disk', 'impersonator_id'])
        ->and($data[0]['key'])->toBe('audits');
});

it('refuses the users export download to a sub-user even with a ready file of their own', function (): void {
    $sub = User::factory()->create();
    $sub->assignRole(makePanelRole('helper', App\Enums\FoundationPanel::Admin, false, 1));
    $export = readyExport($sub, ['key' => 'users']);

    $this->actingAs($sub)->get(route('exports.download', $export->uuid))->assertForbidden();
});

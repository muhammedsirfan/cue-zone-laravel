<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// Each export is a complete copy of one person's data. Leaving them on disk gives
// that data a second home with no retention of its own.

// A directory of its own per test: the pruner deletes from a real path, and two
// parallel workers sharing one would reap each other's fixtures.
beforeEach(function (): void {
    config(['privacy.export_path' => storage_path('app/testing/exports-'.Str::random(16))]);
    File::ensureDirectoryExists((string) config('privacy.export_path'));
});

afterEach(function (): void {
    File::deleteDirectory((string) config('privacy.export_path'));
});

/** Write an export file with a given age. */
function seedExport(string $name, int $daysOld): string
{
    $path = config('privacy.export_path').'/'.$name;
    File::put($path, '{"subject":{}}');
    touch($path, now()->subDays($daysOld)->getTimestamp());

    return $path;
}

it('deletes exports past the window and keeps recent ones', function (): void {
    $stale = seedExport('personal-data-old.json', 30);
    $fresh = seedExport('personal-data-new.json', 1);

    $this->artisan('privacy:prune-exports', ['--days' => 7])->assertSuccessful();

    expect(File::exists($stale))->toBeFalse()
        ->and(File::exists($fresh))->toBeTrue();
});

it('is disabled by a zero window', function (): void {
    $stale = seedExport('personal-data-old.json', 365);

    $this->artisan('privacy:prune-exports', ['--days' => 0])->assertSuccessful();

    expect(File::exists($stale))->toBeTrue();
});

it('copes with the directory not existing yet', function (): void {
    File::deleteDirectory((string) config('privacy.export_path'));

    $this->artisan('privacy:prune-exports')->assertSuccessful();
});

it('reaches exports filed in a per-request subdirectory', function (): void {
    $nested = config('privacy.export_path').'/REQ-2024-001';
    File::ensureDirectoryExists($nested);
    $path = $nested.'/response.json';
    File::put($path, '{}');
    touch($path, now()->subDays(400)->getTimestamp());

    $this->artisan('privacy:prune-exports', ['--days' => 7])->assertSuccessful();

    expect(File::exists($path))->toBeFalse();
});

it('leaves a file that is not an export alone', function (): void {
    $readme = config('privacy.export_path').'/README.txt';
    File::put($readme, 'How we file access requests.');
    touch($readme, now()->subDays(400)->getTimestamp());

    $this->artisan('privacy:prune-exports', ['--days' => 7])->assertSuccessful();

    expect(File::exists($readme))->toBeTrue();

    File::delete($readme);
});

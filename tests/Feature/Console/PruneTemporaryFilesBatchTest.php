<?php

declare(strict_types=1);

use App\Models\TemporaryFile;
use App\Models\User;
use App\Support\Uploads\ImageProcessor;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

it('deletes every stale row even when they span more than one chunk', function (): void {
    Storage::fake('local');

    TemporaryFile::factory()->count(1005)->create(['user_id' => User::factory()->create()->id]);
    TemporaryFile::query()->update([
        'created_at' => now()->subHours(25),
        'updated_at' => now()->subHours(25),
    ]);

    $fresh = TemporaryFile::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);

    $this->artisan('app:prune-temporary-files')->assertSuccessful();

    expect(TemporaryFile::query()->count())->toBe(2)
        ->and(TemporaryFile::query()->whereKey($fresh->pluck('id'))->count())->toBe(2);
});

it('removes image-strip temp files a fatal error left behind, and only those', function (): void {
    Storage::fake('local');
    $disk = Storage::disk('local');
    $stale = now()->subHours(2)->getTimestamp();

    $disk->put('uploads/image/token/'.ImageProcessor::TEMPORARY_PREFIX.'staleOnDisk0000', 'x');
    $disk->put('uploads/image/token/'.ImageProcessor::TEMPORARY_PREFIX.'freshOnDisk0000', 'x');
    $disk->put('uploads/image/token/photo.jpg', 'x');
    $disk->put('other/'.ImageProcessor::TEMPORARY_PREFIX.'outsideUploads0', 'x');

    $temporary = sys_get_temp_dir().'/'.ImageProcessor::TEMPORARY_PREFIX.'staleInTemp0000';
    $unrelated = sys_get_temp_dir().'/imgstrip_prune_test_unrelated';
    $fresh = sys_get_temp_dir().'/'.ImageProcessor::TEMPORARY_PREFIX.'freshInTemp0000';

    foreach ([$temporary, $unrelated, $fresh] as $path) {
        file_put_contents($path, 'x');
    }

    foreach ([$disk->path('uploads/image/token/'.ImageProcessor::TEMPORARY_PREFIX.'staleOnDisk0000'), $disk->path('uploads/image/token/photo.jpg'), $disk->path('other/'.ImageProcessor::TEMPORARY_PREFIX.'outsideUploads0'), $temporary, $unrelated] as $path) {
        touch($path, $stale);
    }

    try {
        $this->artisan('app:prune-temporary-files')->assertSuccessful();

        expect($disk->allFiles())->toEqualCanonicalizing([
            'uploads/image/token/'.ImageProcessor::TEMPORARY_PREFIX.'freshOnDisk0000',
            'uploads/image/token/photo.jpg',
            'other/'.ImageProcessor::TEMPORARY_PREFIX.'outsideUploads0',
        ])
            ->and(file_exists($temporary))->toBeFalse()
            ->and(file_exists($unrelated))->toBeTrue()
            ->and(file_exists($fresh))->toBeTrue();
    } finally {
        File::delete([$temporary, $unrelated, $fresh]);
    }
});

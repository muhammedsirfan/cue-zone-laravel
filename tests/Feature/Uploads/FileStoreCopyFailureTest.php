<?php

declare(strict_types=1);

use App\Helpers\FileHelper;
use App\Models\TemporaryFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('aborts promotion when the copy fails and keeps the staged file', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $token = Str::uuid()->toString();

    Storage::disk('local')->putFileAs(
        "uploads/tmp/{$token}",
        UploadedFile::fake()->image('photo.jpg', 800, 600),
        'photo.jpg',
    );

    TemporaryFile::query()->create(['user_id' => null, 'folder' => $token, 'filename' => 'photo.jpg']);

    $urlPrefix = Storage::disk('public')->url('');

    $failing = Mockery::mock(FilesystemAdapter::class);
    $failing->shouldReceive('url')->andReturn($urlPrefix);
    $failing->shouldReceive('writeStream')->andReturn(false);
    Storage::set('public', $failing);

    expect(fn (): string|array|null => FileHelper::promote($token, 'image', null, ['public']))->toThrow(RuntimeException::class);

    Storage::disk('local')->assertExists("uploads/tmp/{$token}/photo.jpg");
    expect(TemporaryFile::query()->where('folder', $token)->exists())->toBeTrue();
});

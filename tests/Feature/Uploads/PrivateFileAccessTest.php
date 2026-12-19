<?php

declare(strict_types=1);

use App\Helpers\FileHelper;
use App\Models\StoredUpload;
use App\Models\TemporaryFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// A signed URL proves provenance, not possession. These cover the gap that let
// any authenticated holder of a leaked link read any file on a private disk.

beforeEach(function (): void {
    Storage::fake('local');
});

/** Promote a real image onto the private disk and return its `disk:path` reference. */
function promotePrivateImage(User $owner): string
{
    $token = Str::uuid()->toString();

    Storage::disk('local')->putFileAs(
        "uploads/tmp/{$token}",
        UploadedFile::fake()->image('scan.jpg', 400, 300),
        'scan.jpg',
    );

    TemporaryFile::query()->create(['user_id' => $owner->id, 'folder' => $token, 'filename' => 'scan.jpg']);

    return FileHelper::promoteToPrivate($token, 'image', $owner->id);
}

it('streams a private file to the user who uploaded it', function (): void {
    $owner = User::factory()->create();

    $url = FileHelper::url(promotePrivateImage($owner));

    $this->actingAs($owner)->get($url)->assertOk();
});

it('refuses a valid signed url presented by a different user', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    // The intruder holds a URL that is genuinely ours and unexpired — exactly
    // what a forwarded link or a `Referer` leak produces.
    $url = FileHelper::url(promotePrivateImage($owner));

    $this->actingAs($intruder)->get($url)->assertNotFound();
});

it('serves a thumbnail to its owner even though derivatives have no stored_uploads row', function (): void {
    $owner = User::factory()->create();

    $thumbnail = FileHelper::thumbnail(promotePrivateImage($owner), 100);

    $this->actingAs($owner)->get(FileHelper::url($thumbnail))->assertOk();
});

it('refuses a file that no stored_uploads row claims', function (): void {
    $owner = User::factory()->create();
    $reference = promotePrivateImage($owner);

    StoredUpload::query()->where('reference', $reference)->delete();

    $this->actingAs($owner)->get(FileHelper::url($reference))->assertNotFound();
});

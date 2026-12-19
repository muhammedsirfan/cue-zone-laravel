<?php

declare(strict_types=1);

use App\Helpers\FileHelper;
use App\Models\StoredUpload;
use App\Models\TemporaryFile;
use App\Models\User;
use App\Support\Privacy\UserEraser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

it('does not delete business images when a stale account is purged', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $uploader = User::factory()->create();

    $token = Str::uuid()->toString();
    Storage::disk('local')->putFileAs(
        "uploads/tmp/{$token}",
        UploadedFile::fake()->image('bottle.jpg', 400, 300),
        'bottle.jpg',
    );
    TemporaryFile::query()->create(['user_id' => $uploader->id, 'folder' => $token, 'filename' => 'bottle.jpg']);

    $reference = FileHelper::promoteToPublic($token, 'image', $uploader->id);

    // The uploader leaves and is deleted 120 days ago.
    $uploader->delete();
    $uploader->forceFill(['deleted_at' => now()->subDays(120)])->saveQuietly();

    $this->artisan('app:purge-stale-users', ['--days' => 90])->assertSuccessful();

    // The product image belongs to the product, not to the departed employee.
    Storage::disk('public')->assertExists("uploads/image/{$token}/bottle.jpg");
    expect(StoredUpload::query()->where('reference', $reference)->exists())->toBeTrue();
});

/** Promote a real file of a given type and return its reference. */
function promoteAs(User $owner, string $type, string $filename, bool $public = true): string
{
    $token = Str::uuid()->toString();

    Storage::disk('local')->putFileAs(
        "uploads/tmp/{$token}",
        UploadedFile::fake()->image($filename, 300, 200),
        $filename,
    );

    TemporaryFile::query()->create(['user_id' => $owner->id, 'folder' => $token, 'filename' => $filename]);

    return $public
        ? FileHelper::promoteToPublic($token, $type, $owner->id)
        : FileHelper::promoteToPrivate($token, $type, $owner->id);
}

it('deletes the persons own avatar but keeps business assets on full erasure', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $user = User::factory()->create();

    $avatar = promoteAs($user, 'avatar', 'me.jpg');
    $product = promoteAs($user, 'image', 'bottle.jpg');

    app(UserEraser::class)->erase($user);

    // About the person: gone.
    expect(FileHelper::find($avatar))->toBeNull()
        ->and(StoredUpload::query()->where('reference', $avatar)->exists())->toBeFalse();

    // A business asset they merely uploaded: file kept, ownership cleared.
    expect(FileHelper::find($product))->not->toBeNull();
    $row = StoredUpload::query()->where('reference', $product)->first();
    expect($row)->not->toBeNull()->and($row->user_id)->toBeNull();
});

it('leaves every upload alone during the nightly operational purge', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $user = User::factory()->create();
    $avatar = promoteAs($user, 'avatar', 'me.jpg');

    $user->delete();
    $user->forceFill(['deleted_at' => now()->subDays(365)])->saveQuietly();

    $this->artisan('app:purge-stale-users', ['--days' => 90])->assertSuccessful();

    // Uploads are identity-tier: only a deliberate erasure touches them.
    expect(FileHelper::find($avatar))->not->toBeNull();
});

it('removes derivative thumbnails, which have no stored_uploads row of their own', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    $user = User::factory()->create();
    $avatar = promoteAs($user, 'avatar', 'me.jpg');
    $thumbnail = FileHelper::thumbnail($avatar, 120);

    expect(FileHelper::find($thumbnail))->not->toBeNull();

    app(UserEraser::class)->erase($user);

    // The original going while the 120px copy of the same face stays is not erasure.
    expect(FileHelper::find($avatar))->toBeNull()
        ->and(FileHelper::find($thumbnail))->toBeNull();
});

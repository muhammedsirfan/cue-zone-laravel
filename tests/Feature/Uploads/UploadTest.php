<?php

declare(strict_types=1);

use App\Models\TemporaryFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    actingAs(User::factory()->create());
});

it('stages a valid file privately and returns a token with a signed preview url', function (): void {
    $response = post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'])
        ->assertCreated()
        ->assertJsonStructure(['file_token', 'filename', 'url', 'size']);

    $token = $response->json('file_token');

    expect($response->json('filename'))->toBe('photo.jpg')
        ->and($response->json('url'))->toContain('files/staged/'.$token)
        ->and($response->json('url'))->toContain('signature=');

    // Staged on the private disk, and NOT reachable from the public web root.
    Storage::disk('local')->assertExists("uploads/tmp/{$token}/photo.jpg");
    Storage::disk('public')->assertMissing("uploads/tmp/{$token}/photo.jpg");

    expect(TemporaryFile::query()->where('folder', $token)->exists())->toBeTrue();
});

it('rejects a real image uploaded under a mismatched extension', function (): void {
    // Genuine PNG bytes named `evil.html`. On a real upload Symfony sniffs the
    // CONTENTS, so `image` and `mimes:` both pass — this file is a valid PNG.
    // Only the `extensions:` rule notices the name disagrees. Without it the
    // file would be stored as `evil.html` under the public web root and served
    // as HTML from our own origin.
    $canvas = imagecreatetruecolor(10, 10);
    ob_start();
    imagepng($canvas);
    $path = tempnam(sys_get_temp_dir(), 'polyglot').'.html';
    file_put_contents($path, (string) ob_get_clean());

    try {
        post(route('upload'), [
            'file' => new UploadedFile($path, 'evil.html', 'text/html', null, true),
            'type' => 'image',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    } finally {
        File::delete($path);
    }

    expect(TemporaryFile::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('uploads');
});

it('never stores the extension the client supplied', function (): void {
    // `.jpeg` and `.jpg` are both allowed for this type, so the client's own
    // spelling survives — but only because it is on the allowlist.
    $response = post(route('upload'), [
        'file' => UploadedFile::fake()->image('My Photo!.jpg'),
        'type' => 'image',
    ])->assertCreated();

    // Base name slugged, extension allowlisted.
    expect($response->json('filename'))->toBe('my-photo.jpg');
});

it('rejects an unknown upload type with a 422', function (): void {
    post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'nope'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('type');

    expect(TemporaryFile::query()->count())->toBe(0);
});

it('rejects a file that violates the type rules with a 422', function (): void {
    // `image` only accepts images; a PDF must fail validation.
    post(route('upload'), ['file' => UploadedFile::fake()->create('resume.pdf', 12, 'application/pdf'), 'type' => 'image'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    Storage::disk('local')->assertDirectoryEmpty('uploads');
});

it('rejects an oversized file with a 422', function (): void {
    // `document` caps at 10 MB; 20 MB must fail.
    post(route('upload'), ['file' => UploadedFile::fake()->create('huge.pdf', 20_480, 'application/pdf'), 'type' => 'document'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

it('rejects an image whose pixel dimensions exceed the cap', function (): void {
    // `max:` caps bytes, which a decompression bomb sails past — this is the
    // rule that actually stops one. 7000px wide against a 6000px ceiling.
    post(route('upload'), ['file' => UploadedFile::fake()->image('wide.jpg', 7000, 10), 'type' => 'image'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(TemporaryFile::query()->count())->toBe(0);
});

it('refuses further uploads once a user is sitting on too many unclaimed files', function (): void {
    config(['uploads.max_pending_per_user' => 1]);

    post(route('upload'), ['file' => UploadedFile::fake()->image('one.jpg'), 'type' => 'image'])
        ->assertCreated();

    post(route('upload'), ['file' => UploadedFile::fake()->image('two.jpg'), 'type' => 'image'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(TemporaryFile::query()->count())->toBe(1);
});

it('blocks unauthenticated uploads', function (): void {
    Auth::logout();

    post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'], [
        'Accept' => 'application/json',
    ])->assertUnauthorized();
});

describe('staged previews', function (): void {
    it('serves the uploader their own staged file', function (): void {
        $token = post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'])
            ->assertCreated()
            ->json('file_token');

        get(TemporaryFile::query()->where('folder', $token)->sole()->previewUrl())
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    });

    it('refuses an unsigned url', function (): void {
        $token = post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'])
            ->assertCreated()
            ->json('file_token');

        get(route('files.staged', ['token' => $token]))->assertForbidden();
    });

    it('refuses a valid signed url held by another user', function (): void {
        $token = post(route('upload'), ['file' => UploadedFile::fake()->image('photo.jpg'), 'type' => 'image'])
            ->assertCreated()
            ->json('file_token');

        $url = TemporaryFile::query()->where('folder', $token)->sole()->previewUrl();

        // The signature is intact — it proves where the URL came from, not who
        // is holding it, which is why the route re-checks ownership.
        actingAs(User::factory()->create());

        get($url)->assertNotFound();
    });
});

it('caps a long filename so the promoted reference fits its column', function (): void {
    // `stored_uploads.reference` is varchar(191) and the basename is its only
    // unbounded part. Under strict mode the overflow throws AFTER the bytes have
    // been copied to the permanent disk, stranding a file with no ownership row
    // for any retention job to find.
    $token = post(route('upload'), [
        'file' => UploadedFile::fake()->image(str_repeat('a', 220).'.jpg', 200, 200),
        'type' => 'image',
    ])->assertCreated()->json('file_token');

    $reference = App\Helpers\FileHelper::promoteToPublic($token, 'image');

    expect($reference)->not->toBeNull()
        ->and(mb_strlen((string) $reference))->toBeLessThanOrEqual(191)
        ->and(App\Models\StoredUpload::query()->where('reference', $reference)->exists())->toBeTrue();
});

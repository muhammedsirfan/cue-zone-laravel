<?php

declare(strict_types=1);

use App\Helpers\FileHelper;
use App\Models\StoredUpload;
use App\Models\TemporaryFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Promotion is inseparable from the `temporary_files` and `stored_uploads` rows
// that make it owner-scoped, so these exercise the database rather than mocking
// the very thing under test.

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
});

/** Stage a real image on the temp disk, as `POST /api/upload` would. */
function stageImage(?int $userId = null, string $filename = 'photo.jpg', int $width = 800, int $height = 600): string
{
    $token = Str::uuid()->toString();

    Storage::disk('local')->putFileAs(
        "uploads/tmp/{$token}",
        UploadedFile::fake()->image($filename, $width, $height),
        $filename,
    );

    TemporaryFile::query()->create(['user_id' => $userId, 'folder' => $token, 'filename' => $filename]);

    return $token;
}

describe('promote', function (): void {
    // The default disk is PRIVATE. A caller that wants a world-readable URL asks
    // for one with promoteToPublic(); forgetting to must not leak the file.
    it('moves a staged file to the default disk and returns a disk-qualified reference', function (): void {
        $token = stageImage();

        $reference = FileHelper::promote($token, 'image');

        expect($reference)->toBe("local:uploads/image/{$token}/photo.jpg");
        Storage::disk('local')->assertExists("uploads/image/{$token}/photo.jpg");
        Storage::disk('local')->assertMissing("uploads/tmp/{$token}/photo.jpg");
        expect(TemporaryFile::query()->count())->toBe(0);
    });

    it('reads the staged row for update while promoting it', function (): void {
        $token = stageImage();
        $selects = [];
        DB::listen(function ($query) use (&$selects): void {
            if (str_contains($query->sql, 'temporary_files') && str_starts_with(mb_strtolower($query->sql), 'select')) {
                $selects[] = mb_strtolower($query->sql);
            }
        });

        FileHelper::promote($token, 'image');

        expect($selects)->not->toBeEmpty()
            ->and(collect($selects)->every(fn (string $sql): bool => str_ends_with($sql, 'for update')))->toBeTrue();
    });

    it('sends a file to the public disk only when the caller asks for it', function (): void {
        $token = stageImage();

        $reference = FileHelper::promoteToPublic($token, 'image');

        expect($reference)->toBe("public:uploads/image/{$token}/photo.jpg");
        Storage::disk('public')->assertExists("uploads/image/{$token}/photo.jpg");
    });

    it('writes to every requested disk and returns one reference each', function (): void {
        $token = stageImage();

        $references = FileHelper::promote($token, 'image', null, ['public', 'local']);

        expect($references)->toBe([
            'public' => "public:uploads/image/{$token}/photo.jpg",
            'local' => "local:uploads/image/{$token}/photo.jpg",
        ]);
        Storage::disk('public')->assertExists("uploads/image/{$token}/photo.jpg");
        Storage::disk('local')->assertExists("uploads/image/{$token}/photo.jpg");
    });

    it('returns an already-stored reference unchanged so an unedited form keeps its file', function (): void {
        $reference = 'public:uploads/image/'.Str::uuid()->toString().'/b.jpg';

        expect(FileHelper::promote($reference, 'image'))->toBe($reference);
    });

    it('refuses a token owned by another user', function (): void {
        $owner = User::factory()->create();
        $token = stageImage($owner->id);

        expect(FileHelper::promote($token, 'image', $owner->id + 1))->toBeNull();
        Storage::disk('local')->assertExists("uploads/tmp/{$token}/photo.jpg");
    });

    it('returns null rather than storing a value the user supplied for themselves', function (?string $value): void {
        expect(FileHelper::promote($value, 'image'))->toBeNull();
    })->with([
        'null' => null,
        'blank' => '   ',
        'external url' => 'https://evil.example/tracker.gif',
        'protocol relative' => '//evil.example/tracker.gif',
        'traversal' => 'uploads/../../../.env',
        'disk-qualified traversal' => 'public:uploads/../../../.env',
        'unknown disk' => 'nope:uploads/image/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/x.jpg',
        'arbitrary path' => 'etc/passwd',
        // A bare path names no disk, so it cannot say where the file lives.
        // Only `disk:path`, or a URL this app emitted, is a reference.
        'bare path' => 'uploads/image/aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa/x.jpg',
        'unknown token' => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
    ]);

    it('reports failure instead of a dead reference when the staged file is gone', function (): void {
        $token = stageImage();
        Storage::disk('local')->deleteDirectory("uploads/tmp/{$token}");

        expect(FileHelper::promote($token, 'image'))->toBeNull();
        expect(TemporaryFile::query()->count())->toBe(0);
    });
});

describe('promoteImagesInHtml', function (): void {
    it('promotes a staged editor image without adding an xml prefix', function (): void {
        $token = stageImage(filename: 'inline.jpg');

        $html = FileHelper::promoteImagesInHtml('<p>Hi <img src="http://localhost/files/staged/'.$token.'/inline.jpg"></p>', 'editor');

        expect($html)->toStartWith('<p>Hi')
            ->not->toContain('xml')
            ->not->toContain('/files/staged/')
            ->toContain("uploads/editor/{$token}/inline.jpg");
    });
});

describe('thumbnail', function (): void {
    it('writes a downscaled sibling and returns its own reference', function (): void {
        $token = stageImage(filename: 'big.jpg', width: 1200, height: 900);
        $reference = FileHelper::promoteToPublic($token, 'image');

        $thumbnail = FileHelper::thumbnail($reference, 300);

        expect($thumbnail)->toBe("public:uploads/image/{$token}/big_300x300.jpg");

        [$width, $height] = getimagesize(Storage::disk('public')->path("uploads/image/{$token}/big_300x300.jpg"));

        expect($width)->toBe(300)->and($height)->toBe(225); // 4:3 preserved.
        // The original is untouched.
        Storage::disk('public')->assertExists("uploads/image/{$token}/big.jpg");
    });

    it('returns null for anything that is not a stored image of ours', function (): void {
        expect(FileHelper::thumbnail('https://evil.example/x.png'))->toBeNull();
        expect(FileHelper::thumbnail(null))->toBeNull();
    });
});

describe('deleteRemovedPromotedImages', function (): void {
    it('deletes images dropped from the body, scoped to the type folder', function (): void {
        $kept = Str::uuid()->toString();
        $dropped = Str::uuid()->toString();
        $other = Str::uuid()->toString();

        foreach ([[$kept, 'editor'], [$dropped, 'editor'], [$other, 'image']] as [$token, $type]) {
            Storage::disk('public')->put("uploads/{$type}/{$token}/a.png", 'x');
            StoredUpload::query()->create([
                'reference' => "public:uploads/{$type}/{$token}/a.png",
                'type' => $type,
                'user_id' => null,
            ]);
        }

        $previous = '<img src="/storage/uploads/editor/'.$dropped.'/a.png">'
            .'<img src="/storage/uploads/editor/'.$kept.'/a.png">'
            .'<img src="/storage/uploads/image/'.$other.'/a.png">';

        FileHelper::deleteRemovedPromotedImages(
            $previous,
            '<img src="/storage/uploads/editor/'.$kept.'/a.png">',
            'editor',
        );

        Storage::disk('public')->assertMissing("uploads/editor/{$dropped}/a.png");
        Storage::disk('public')->assertExists("uploads/editor/{$kept}/a.png");
        // A different type folder is never touched.
        Storage::disk('public')->assertExists("uploads/image/{$other}/a.png");
    });

    it('will not delete a file another user uploaded', function (): void {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $token = Str::uuid()->toString();

        Storage::disk('public')->put("uploads/editor/{$token}/victim.png", 'x');
        StoredUpload::query()->create([
            'reference' => "public:uploads/editor/{$token}/victim.png",
            'type' => 'editor',
            'user_id' => $victim->id,
        ]);

        // The attacker pasted the victim's image into their own body, saved,
        // and has now removed it again.
        FileHelper::deleteRemovedPromotedImages(
            '<img src="/storage/uploads/editor/'.$token.'/victim.png">',
            '<p>gone</p>',
            'editor',
            $attacker->id,
        );

        Storage::disk('public')->assertExists("uploads/editor/{$token}/victim.png");
    });
});

describe('delete', function (): void {
    it('deletes from a reference and from a url we emitted', function (): void {
        $token = Str::uuid()->toString();
        Storage::disk('public')->put("uploads/image/{$token}/a.jpg", 'x');
        Storage::disk('public')->put("uploads/image/{$token}/b.jpg", 'x');

        FileHelper::delete("public:uploads/image/{$token}/a.jpg");
        FileHelper::delete(Storage::disk('public')->url("uploads/image/{$token}/b.jpg"));

        Storage::disk('public')->assertMissing("uploads/image/{$token}/a.jpg");
        Storage::disk('public')->assertMissing("uploads/image/{$token}/b.jpg");
    });
});

<?php

declare(strict_types=1);

use App\Helpers\FileHelper;
use App\Support\Uploads\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

// Only the parts of FileHelper that touch neither the database nor a token
// live here. Promotion is inseparable from the rows that make it owner-scoped,
// so those cases are feature tests: see tests/Feature/Uploads/FileHelperTest.php.

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
});

describe('sanitizeHtml', function (): void {
    it('strips script, event handlers and javascript urls', function (string $payload, string $mustNotContain): void {
        expect(FileHelper::sanitizeHtml($payload))->not->toContain($mustNotContain);
    })->with([
        'script tag' => ['<p>hi</p><script>alert(1)</script>', '<script'],
        'onerror' => ['<img src="x" onerror="alert(1)">', 'onerror'],
        'onclick' => ['<p onclick="alert(1)">hi</p>', 'onclick'],
        'javascript href' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
        'iframe' => ['<iframe src="https://evil.example"></iframe>', '<iframe'],
        'style tag' => ['<style>body{display:none}</style>', '<style'],
    ]);

    it('keeps the formatting the editor actually emits', function (): void {
        $html = FileHelper::sanitizeHtml(
            '<p style="text-align:center">a <strong>b</strong> <em>c</em> <mark>d</mark></p>'
            .'<ul><li>x</li></ul><table><tr><td>y</td></tr></table>'
        );

        expect($html)
            ->toContain('text-align:center')
            ->toContain('<strong>')
            ->toContain('<mark>')
            ->toContain('<li>')
            ->toContain('<td>');
    });
});

describe('promoteImagesInHtml', function (): void {
    it('sanitizes html that contains no staged image', function (): void {
        $html = '<p>Text</p><img src="https://cdn.test/logo.png" /><script>alert(1)</script>';

        expect(FileHelper::promoteImagesInHtml($html, 'editor'))
            ->toContain('https://cdn.test/logo.png')
            ->not->toContain('<script');
    });
});

describe('processImage', function (): void {
    it('optimizes a stored image in place without corrupting it', function (): void {
        Storage::disk('public')->putFileAs('uploads/image/token', UploadedFile::fake()->image('cover.jpg', 200, 200), 'cover.jpg');

        FileHelper::processImage(new StoredFile('public', 'uploads/image/token/cover.jpg'), null, null, true);

        Storage::disk('public')->assertExists('uploads/image/token/cover.jpg');
    });

    it('downscales an oversized image to fit within the configured bounds', function (): void {
        Storage::disk('public')->putFileAs('uploads/image/token', UploadedFile::fake()->image('big.jpg', 4000, 3000), 'big.jpg');

        FileHelper::processImage(new StoredFile('public', 'uploads/image/token/big.jpg'), 2000, 2000, false);

        [$width, $height] = getimagesize(Storage::disk('public')->path('uploads/image/token/big.jpg'));

        // Aspect ratio (4:3) preserved.
        expect($width)->toBe(2000)->and($height)->toBe(1500);
    });

    it('downscales on a remote disk by round-tripping through a local temp file', function (): void {
        // Covers the branch taken for a disk declared with a non-local driver,
        // which downloads, processes and writes back. Note the fake filesystem
        // is local underneath, so this asserts the branch's OUTPUT is correct —
        // the guard itself is the driver check in withLocalCopy(), which exists
        // because FilesystemAdapter::path() is defined for every driver
        // (returning a bucket key on S3) and so cannot identify a local disk.
        Storage::set('remote', Storage::fake('remote'));
        config(['filesystems.disks.remote.driver' => 's3']);

        Storage::disk('remote')->putFileAs(
            'uploads/image/token',
            UploadedFile::fake()->image('big.jpg', 4000, 3000),
            'big.jpg',
        );

        FileHelper::processImage(new StoredFile('remote', 'uploads/image/token/big.jpg'), 2000, 2000, false);

        $processed = tempnam(sys_get_temp_dir(), 'assert').'.jpg';
        file_put_contents($processed, Storage::disk('remote')->get('uploads/image/token/big.jpg'));
        [$width, $height] = getimagesize($processed);
        File::delete($processed);

        expect($width)->toBe(2000)->and($height)->toBe(1500);
    });

    it('leaves an image already within bounds untouched', function (): void {
        Storage::disk('public')->putFileAs('uploads/image/token', UploadedFile::fake()->image('small.jpg', 800, 600), 'small.jpg');

        FileHelper::processImage(new StoredFile('public', 'uploads/image/token/small.jpg'), 2000, 2000, false);

        [$width, $height] = getimagesize(Storage::disk('public')->path('uploads/image/token/small.jpg'));

        expect($width)->toBe(800)->and($height)->toBe(600);
    });
});

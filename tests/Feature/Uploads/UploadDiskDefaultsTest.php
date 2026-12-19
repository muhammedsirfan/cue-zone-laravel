<?php

declare(strict_types=1);

use App\Support\Uploads\HtmlContent;
use App\Support\Uploads\StoredFile;
use Illuminate\Support\Str;

// The default destination is private, so forgetting to choose fails closed. The
// editor is the one place that CANNOT take a private disk, because it persists a
// resolved URL into the stored body.

it('defaults promotion to a private disk', function (): void {
    expect(StoredFile::isPublicDisk((string) config('uploads.default_disk')))->toBeFalse();
});

it('keeps a genuinely public disk available for explicit call sites', function (): void {
    expect(StoredFile::isPublicDisk((string) config('uploads.public_disk')))->toBeTrue();
});

it('refuses to promote editor images onto a private disk', function (): void {
    $html = '<p><img src="http://localhost/files/staged/'.Str::uuid()->toString().'/a.jpg"></p>';

    expect(fn (): string => HtmlContent::promoteImagesInHtml($html, 'editor', null, 'local'))
        ->toThrow(InvalidArgumentException::class);
});

it('resolves the public disk when the editor caller names none', function (): void {
    // No staged image, so nothing is promoted — this asserts the default does not
    // throw, which is what proves it resolved to a public disk rather than the
    // now-private `default_disk`.
    expect(HtmlContent::promoteImagesInHtml('<p>Plain text</p>', 'editor'))->toContain('Plain text');
});

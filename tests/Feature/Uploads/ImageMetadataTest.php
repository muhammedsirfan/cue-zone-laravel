<?php

declare(strict_types=1);

use App\Models\TemporaryFile;
use App\Models\User;
use App\Support\Uploads\FileStore;
use App\Support\Uploads\HtmlContent;
use App\Support\Uploads\ImageProcessor;
use App\Support\Uploads\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

// The fixtures are built here, byte by byte, so no binary blob is committed.

beforeEach(function (): void {
    Storage::fake('local');
    Storage::fake('public');
});

/** A little-endian TIFF block holding an orientation, camera, time and GPS tags, as an EXIF payload carries them. */
function metadataTiff(int $orientation): string
{
    $gpsOffset = 8 + 2 + (5 * 12) + 4;
    $rationalOffset = $gpsOffset + 2 + (2 * 12) + 4;
    $makeOffset = $rationalOffset + 24;
    $modelOffset = $makeOffset + 6;
    $dateOffset = $modelOffset + 8;

    return 'II'.pack('vV', 42, 8)
        .pack('v', 5)
        .pack('vvVV', 0x010F, 2, 6, $makeOffset)
        .pack('vvVV', 0x0110, 2, 8, $modelOffset)
        .pack('vvVv', 0x0112, 3, 1, $orientation)."\0\0"
        .pack('vvVV', 0x0132, 2, 20, $dateOffset)
        .pack('vvVV', 0x8825, 4, 1, $gpsOffset)
        .pack('V', 0)
        .pack('v', 2)
        .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
        .pack('vvVV', 0x0002, 5, 3, $rationalOffset)
        .pack('V', 0)
        .pack('VVVVVV', 26, 1, 13, 1, 0, 1)
        ."Canon\0"
        ."EOS R50\0"
        ."2026:10:26 12:00:00\0";
}

function metadataXmp(): string
{
    return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
        .'<rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/" exif:GPSLatitude="26,13.0N"/></rdf:RDF></x:xmpmeta>';
}

/** A canvas whose left half is red and right half blue, so a rotation is visible in its pixels. */
function metadataCanvas(int $width, int $height): GdImage
{
    $canvas = imagecreatetruecolor($width, $height);
    imagefilledrectangle($canvas, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($canvas, 255, 0, 0));
    imagefilledrectangle($canvas, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($canvas, 0, 0, 255));

    return $canvas;
}

/** A JPEG carrying EXIF (orientation and GPS), XMP, IPTC and COM segments straight after its SOI marker. */
function jpegWithMetadata(int $width = 40, int $height = 20, int $orientation = 6): string
{
    ob_start();
    imagejpeg(metadataCanvas($width, $height), null, 95);
    $jpeg = (string) ob_get_clean();

    $segment = fn (int $marker, string $payload): string => "\xFF".chr($marker).pack('n', mb_strlen($payload, '8bit') + 2).$payload;
    $iptc = "\x1C\x02\x5A".pack('n', 6).'Manama';
    $photoshop = "Photoshop 3.0\0".'8BIM'.pack('n', 0x0404)."\0\0".pack('N', mb_strlen($iptc, '8bit')).$iptc;

    return "\xFF\xD8"
        .$segment(0xE1, "Exif\0\0".metadataTiff($orientation))
        .$segment(0xE1, "http://ns.adobe.com/xap/1.0/\0".metadataXmp())
        .$segment(0xED, $photoshop)
        .$segment(0xFE, 'Taken at Seef Mall')
        .mb_substr($jpeg, 2, null, '8bit');
}

function pngChunk(string $type, string $data): string
{
    return pack('N', mb_strlen($data, '8bit')).$type.$data.pack('N', crc32($type.$data));
}

/**
 * A PNG with `tEXt`, `iTXt`, `zTXt` and `eXIf` chunks after its IHDR.
 *
 * @param  string  $extra  Further encoded chunks, placed after the IHDR
 */
function pngWithMetadata(int $orientation = 1, string $extra = ''): string
{
    ob_start();
    imagepng(metadataCanvas(30, 20));
    $png = (string) ob_get_clean();

    // Signature (8) plus the IHDR chunk (4 + 4 + 13 + 4).
    $afterHeader = 8 + 25;

    return mb_substr($png, 0, $afterHeader, '8bit')
        .pngChunk('tEXt', "Comment\0Road 1234, Manama")
        .pngChunk('iTXt', "XML:com.adobe.xmp\0\0\0\0\0".metadataXmp())
        .pngChunk('zTXt', "Comment\0\0".gzcompress('Road 1234, Manama'))
        .pngChunk('eXIf', metadataTiff($orientation))
        .$extra
        .mb_substr($png, $afterHeader, null, '8bit');
}

function webpChunk(string $type, string $data): string
{
    $length = mb_strlen($data, '8bit');

    return $type.pack('V', $length).$data.($length % 2 === 1 ? "\0" : '');
}

/**
 * An extended-format WebP (VP8X) with an `EXIF` and an `XMP ` chunk.
 *
 * @param  string  $extra  Further encoded chunks, placed after the VP8X
 */
function webpWithMetadata(int $width = 30, int $height = 20, int $orientation = 1, string $extra = ''): string
{
    ob_start();
    imagewebp(metadataCanvas($width, $height), null, 90);
    $webp = (string) ob_get_clean();

    $vp8x = chr(0x08 | 0x04)."\0\0\0"
        .mb_substr(pack('V', $width - 1), 0, 3, '8bit')
        .mb_substr(pack('V', $height - 1), 0, 3, '8bit');

    $chunks = webpChunk('VP8X', $vp8x)
        .$extra
        .mb_substr($webp, 12, null, '8bit')
        .webpChunk('EXIF', metadataTiff($orientation))
        .webpChunk('XMP ', metadataXmp());

    return 'RIFF'.pack('V', 4 + mb_strlen($chunks, '8bit')).'WEBP'.$chunks;
}

/** @return list<string> */
function pngChunkTypes(string $png): array
{
    $types = [];

    for ($offset = 8; $offset + 8 <= mb_strlen($png, '8bit');) {
        $length = unpack('N', mb_substr($png, $offset, 4, '8bit'))[1];
        $types[] = mb_substr($png, $offset + 4, 4, '8bit');
        $offset += 12 + $length;
    }

    return $types;
}

/** @return list<string> */
function webpChunkTypes(string $webp): array
{
    $types = [];

    for ($offset = 12; $offset + 8 <= mb_strlen($webp, '8bit');) {
        $length = unpack('V', mb_substr($webp, $offset + 4, 4, '8bit'))[1];
        $types[] = mb_substr($webp, $offset, 4, '8bit');
        $offset += 8 + $length + ($length % 2);
    }

    return $types;
}

/** @return list<string> every segment before the first scan, as "E1" for the marker 0xFFE1 (APP1) */
function jpegSegmentMarkers(string $jpeg): array
{
    $markers = [];

    for ($offset = 2; $offset + 4 <= mb_strlen($jpeg, '8bit') && $jpeg[$offset] === "\xFF" && $jpeg[$offset + 1] !== "\xDA";) {
        $markers[] = mb_strtoupper(bin2hex($jpeg[$offset + 1]));
        $offset += 2 + unpack('n', $jpeg, $offset + 2)[1];
    }

    return $markers;
}

/** The first segment of a JPEG with this marker, payload only. */
function jpegSegmentPayload(string $jpeg, int $marker): ?string
{
    for ($offset = 2; $offset + 4 <= mb_strlen($jpeg, '8bit') && $jpeg[$offset] === "\xFF" && $jpeg[$offset + 1] !== "\xDA";) {
        $length = unpack('n', $jpeg, $offset + 2)[1];

        if (ord($jpeg[$offset + 1]) === $marker) {
            return mb_substr($jpeg, $offset + 4, $length - 2, '8bit');
        }

        $offset += 2 + $length;
    }

    return null;
}

/** @return array<int, int> the tags of IFD0 in a little-endian TIFF block, and their short values */
function tiffTags(string $tiff): array
{
    $tags = [];
    $entries = unpack('v', $tiff, unpack('V', $tiff, 4)[1])[1];

    for ($entry = 0; $entry < $entries; $entry++) {
        $at = unpack('V', $tiff, 4)[1] + 2 + ($entry * 12);
        $tags[unpack('v', $tiff, $at)[1]] = unpack('v', $tiff, $at + 8)[1];
    }

    return $tags;
}

/** The data of the first chunk of this type in a PNG, or null. */
function pngChunkData(string $png, string $type): ?string
{
    for ($offset = 8; $offset + 8 <= mb_strlen($png, '8bit');) {
        $length = unpack('N', $png, $offset)[1];

        if (mb_substr($png, $offset + 4, 4, '8bit') === $type) {
            return mb_substr($png, $offset + 8, $length, '8bit');
        }

        $offset += 12 + $length;
    }

    return null;
}

/** The data of the first chunk of this type in a WebP, or null. */
function webpChunkData(string $webp, string $type): ?string
{
    for ($offset = 12; $offset + 8 <= mb_strlen($webp, '8bit');) {
        $length = unpack('V', $webp, $offset + 4)[1];

        if (mb_substr($webp, $offset, 4, '8bit') === $type) {
            return mb_substr($webp, $offset + 8, $length, '8bit');
        }

        $offset += 8 + $length + ($length % 2);
    }

    return null;
}

/** The TIFF block holds the orientation and nothing else: no GPS, camera or time tag, and no bytes past its one entry. */
function expectOnlyOrientation(?string $tiff, int $orientation): void
{
    expect($tiff)->not->toBeNull()
        ->and(tiffTags((string) $tiff))->toBe([0x0112 => $orientation])
        ->and(mb_strlen((string) $tiff, '8bit'))->toBe(26)
        ->and($tiff)->not->toContain('Canon')->not->toContain('EOS R50')->not->toContain('2026:10:26');
}

function expectOnlyJpegOrientation(string $jpeg, int $orientation): void
{
    $exif = jpegSegmentPayload($jpeg, 0xE1);

    expect($exif)->toStartWith("Exif\0\0")
        ->and(array_count_values(jpegSegmentMarkers($jpeg))['E1'])->toBe(1);

    expectOnlyOrientation(mb_substr((string) $exif, 6, null, '8bit'), $orientation);
}

function expectNoJpegMetadata(string $path): void
{
    $bytes = (string) file_get_contents($path);
    $exif = @exif_read_data($path);

    expect(is_array($exif) ? array_keys($exif) : [])->not->toContain('GPSLatitude', 'Orientation')
        ->and($bytes)->not->toContain("Exif\0\0")
        ->and($bytes)->not->toContain('http://ns.adobe.com/xap/1.0/')
        ->and($bytes)->not->toContain('Photoshop 3.0')
        ->and($bytes)->not->toContain('Seef Mall')
        ->and($bytes)->not->toContain('Manama')
        ->and($bytes)->not->toContain('CREATOR: gd-jpeg')
        ->and(getimagesize($path)[2] ?? null)->toBe(IMAGETYPE_JPEG)
        ->and(imagecreatefromstring($bytes))->toBeInstanceOf(GdImage::class);
}

function storeLocalImage(string $name, string $bytes): StoredFile
{
    Storage::disk('local')->put("uploads/image/token/{$name}", $bytes);

    return new StoredFile('local', "uploads/image/token/{$name}");
}

/** The bytes from the first SOS marker on: what a decoder would expand, untouched by a byte-level strip. */
function jpegScanData(string $jpeg): string
{
    return mb_substr($jpeg, (int) mb_strpos($jpeg, "\xFF\xDA", 0, '8bit'), null, '8bit');
}

/** Four quadrants, so every mirror and rotation is told apart by its corners. */
function quadrantJpeg(int $orientation): string
{
    $canvas = imagecreatetruecolor(40, 20);
    imagefilledrectangle($canvas, 0, 0, 19, 9, (int) imagecolorallocate($canvas, 255, 0, 0));
    imagefilledrectangle($canvas, 20, 0, 39, 9, (int) imagecolorallocate($canvas, 0, 255, 0));
    imagefilledrectangle($canvas, 0, 10, 19, 19, (int) imagecolorallocate($canvas, 0, 0, 255));
    imagefilledrectangle($canvas, 20, 10, 39, 19, (int) imagecolorallocate($canvas, 255, 255, 255));
    ob_start();
    imagejpeg($canvas, null, 95);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0".metadataTiff($orientation);

    return "\xFF\xD8\xFF\xE1".pack('n', mb_strlen($exif, '8bit') + 2).$exif.mb_substr($jpeg, 2, null, '8bit');
}

function quadrantName(GdImage $image, int $x, int $y): string
{
    $colour = imagecolorsforindex($image, imagecolorat($image, $x, $y));

    return match (true) {
        $colour['red'] > 200 && $colour['green'] > 200 && $colour['blue'] > 200 => 'BR',
        $colour['red'] > 200 => 'TL',
        $colour['green'] > 200 => 'TR',
        default => 'BL',
    };
}

it('builds fixtures that really carry metadata', function (): void {
    $jpeg = storeLocalImage('fixture.jpg', jpegWithMetadata());
    $exif = exif_read_data(Storage::disk('local')->path($jpeg->path));

    expect($exif['Orientation'])->toBe(6)
        ->and($exif)->toHaveKey('GPSLatitude')
        ->and(mb_strpos(jpegWithMetadata(), 'Seef Mall'))->not->toBeFalse()
        ->and(pngChunkTypes(pngWithMetadata()))->toContain('tEXt', 'iTXt', 'zTXt', 'eXIf')
        ->and(webpChunkTypes(webpWithMetadata()))->toContain('EXIF', 'XMP ');
});

it('defaults the decode ceiling to 50 megapixels', function (): void {
    expect(config('uploads.max_megapixels'))->toBe(50);
});

it('strips EXIF, GPS, XMP and IPTC from a JPEG and keeps it upright', function (): void {
    $file = storeLocalImage('photo.jpg', jpegWithMetadata(40, 20, 6));
    $path = Storage::disk('local')->path($file->path);

    ImageProcessor::processImage($file, null, null, false);

    expectNoJpegMetadata($path);

    // Orientation 6 means "turn 90° clockwise to view": the 40x20 landscape becomes a 20x40
    // portrait, and its red left half becomes the top.
    $image = imagecreatefromjpeg($path);
    $top = imagecolorsforindex($image, imagecolorat($image, 10, 5));
    $bottom = imagecolorsforindex($image, imagecolorat($image, 10, 34));

    expect([imagesx($image), imagesy($image)])->toBe([20, 40])
        ->and($top['red'])->toBeGreaterThan(200)->and($top['blue'])->toBeLessThan(60)
        ->and($bottom['blue'])->toBeGreaterThan(200)->and($bottom['red'])->toBeLessThan(60);
});

it('strips a JPEG even when no optimizer pass runs', function (): void {
    $file = storeLocalImage('photo.jpg', jpegWithMetadata());

    ImageProcessor::processImage($file, null, null, false);

    expectNoJpegMetadata(Storage::disk('local')->path($file->path));
});

it('fits the oriented image inside the downscale box', function (): void {
    $file = storeLocalImage('tall.jpg', jpegWithMetadata(400, 200, 6));

    ImageProcessor::processImage($file, 100, 100, true);

    expect(array_slice((array) getimagesize(Storage::disk('local')->path($file->path)), 0, 2))->toBe([50, 100]);
});

it('drops tEXt, iTXt and eXIf chunks from a PNG', function (): void {
    $file = storeLocalImage('plan.png', pngWithMetadata());
    $path = Storage::disk('local')->path($file->path);

    ImageProcessor::processImage($file, null, null, false);

    $bytes = (string) file_get_contents($path);

    expect(pngChunkTypes($bytes))->not->toContain('tEXt', 'iTXt', 'zTXt', 'eXIf')
        ->and($bytes)->not->toContain('Manama')
        ->and(array_slice((array) getimagesize($path), 0, 3))->toBe([30, 20, IMAGETYPE_PNG])
        ->and(imagecreatefromstring($bytes))->toBeInstanceOf(GdImage::class);
});

it('drops EXIF and XMP chunks from a WebP', function (): void {
    if (! (gd_info()['WebP Support'] ?? false)) {
        $this->markTestSkipped('This GD build cannot read or write WebP.');
    }

    $file = storeLocalImage('site.webp', webpWithMetadata());
    $path = Storage::disk('local')->path($file->path);

    ImageProcessor::processImage($file, null, null, false);

    $bytes = (string) file_get_contents($path);

    expect(webpChunkTypes($bytes))->not->toContain('EXIF', 'XMP ')
        ->and($bytes)->not->toContain('GPSLatitude')
        ->and(array_slice((array) getimagesize($path), 0, 3))->toBe([30, 20, IMAGETYPE_WEBP])
        ->and(imagecreatefromstring($bytes))->toBeInstanceOf(GdImage::class);
});

it('strips an image on a remote disk too', function (): void {
    Storage::set('remote', Storage::fake('remote'));
    config(['filesystems.disks.remote.driver' => 's3']);
    Storage::disk('remote')->put('uploads/image/token/photo.jpg', jpegWithMetadata());

    ImageProcessor::processImage(new StoredFile('remote', 'uploads/image/token/photo.jpg'), null, null, false);

    expectNoJpegMetadata(Storage::disk('remote')->path('uploads/image/token/photo.jpg'));
});

it('leaves a GIF as it is', function (): void {
    $file = storeLocalImage('loop.gif', base64_decode('R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==', true));
    $before = Storage::disk('local')->get($file->path);

    ImageProcessor::processImage($file, 2000, 2000, false);

    expect(Storage::disk('local')->get($file->path))->toBe($before);
});

it('strips a decompression bomb without decoding it and logs a warning', function (): void {
    Log::spy();
    config(['uploads.max_megapixels' => 1]);
    $bytes = jpegWithMetadata(1001, 1000);
    $file = storeLocalImage('bomb.jpg', $bytes);
    $path = Storage::disk('local')->path($file->path);

    ImageProcessor::processImage($file, 100, 100, true);

    $after = (string) file_get_contents($path);

    expect(jpegScanData($after))->toBe(jpegScanData($bytes))
        ->and(array_slice((array) getimagesize($path), 0, 2))->toBe([1001, 1000])
        ->and($after)->not->toContain('http://ns.adobe.com/xap/1.0/')
        ->and($after)->not->toContain('Photoshop 3.0');

    expectOnlyJpegOrientation($after, 6);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context === ['mime' => 'image/jpeg', 'pixels' => 1_001_000]);
});

it('strips an over-budget PNG and WebP without decoding them', function (): void {
    config(['uploads.max_megapixels' => 0]);
    $png = storeLocalImage('bomb.png', pngWithMetadata());
    $webp = storeLocalImage('bomb.webp', webpWithMetadata());

    ImageProcessor::processImage($png, 10, 10, false);
    ImageProcessor::processImage($webp, 10, 10, false);

    $pngBytes = (string) Storage::disk('local')->get($png->path);
    $webpBytes = (string) Storage::disk('local')->get($webp->path);

    expect(pngChunkTypes($pngBytes))->not->toContain('tEXt', 'iTXt', 'zTXt', 'eXIf')
        ->and(array_slice((array) getimagesizefromstring($pngBytes), 0, 2))->toBe([30, 20])
        ->and(webpChunkTypes($webpBytes))->not->toContain('EXIF', 'XMP ')
        ->and(ord(mb_substr($webpBytes, 20, 1, '8bit')) & 0x0C)->toBe(0)
        ->and(array_slice((array) getimagesizefromstring($webpBytes), 0, 2))->toBe([30, 20])
        ->and(imagecreatefromstring($webpBytes))->toBeInstanceOf(GdImage::class);
});

it('keeps only the orientation of an over-budget PNG and WebP', function (): void {
    config(['uploads.max_megapixels' => 0]);
    $png = storeLocalImage('bomb.png', pngWithMetadata(8));
    $webp = storeLocalImage('bomb.webp', webpWithMetadata(30, 20, 8));

    ImageProcessor::processImage($png, null, null, false);
    ImageProcessor::processImage($webp, null, null, false);

    $pngBytes = (string) Storage::disk('local')->get($png->path);
    $webpBytes = (string) Storage::disk('local')->get($webp->path);

    expectOnlyOrientation(pngChunkData($pngBytes, 'eXIf'), 8);
    expectOnlyOrientation(webpChunkData($webpBytes, 'EXIF'), 8);

    expect(pngChunkTypes($pngBytes))->toContain('eXIf')
        ->and(array_search('eXIf', pngChunkTypes($pngBytes), true))->toBeLessThan((int) array_search('IDAT', pngChunkTypes($pngBytes), true))
        ->and(ord((string) webpChunkData($webpBytes, 'VP8X')[0]) & 0x0C)->toBe(0x08)
        ->and(webpChunkTypes($webpBytes)[0])->toBe('VP8X')
        ->and(imagecreatefromstring($pngBytes))->toBeInstanceOf(GdImage::class);
});

it('writes no orientation back for an upright over-budget image', function (): void {
    config(['uploads.max_megapixels' => 0]);
    $jpeg = storeLocalImage('bomb.jpg', jpegWithMetadata(40, 20, 1));

    ImageProcessor::processImage($jpeg, null, null, false);

    expect(jpegSegmentMarkers((string) Storage::disk('local')->get($jpeg->path)))->not->toContain('E1');
});

it('keeps only the colour segments of an over-budget JPEG', function (): void {
    config(['uploads.max_megapixels' => 0]);
    $segment = fn (int $marker, string $payload): string => "\xFF".chr($marker).pack('n', mb_strlen($payload, '8bit') + 2).$payload;
    $original = jpegWithMetadata(40, 20, 6);
    $bytes = "\xFF\xD8"
        .$segment(0xEB, "JP\0\0jumb c2pa manifest")
        .$segment(0xEC, "Ducky\0\0\0 Seef Mall")
        .$segment(0xE3, "Meta\0\0 Seef Mall")
        .$segment(0xF0, 'JPG0 Seef Mall')
        .$segment(0xE2, "MPF\0 preview")
        .$segment(0xE2, "ICC_PROFILE\0\x01\x01 profile bytes")
        .$segment(0xEE, "Adobe\0\x64\0\0\0\0\0")
        .mb_substr($original, 2, null, '8bit');
    $file = storeLocalImage('bomb.jpg', $bytes);

    ImageProcessor::processImage($file, null, null, false);

    $after = (string) Storage::disk('local')->get($file->path);
    $markers = jpegSegmentMarkers($after);

    expect($markers)->not->toContain('EB', 'EC', 'E3', 'ED', 'FE', 'F0')
        ->and(array_count_values($markers)['E2'])->toBe(1)
        ->and(jpegSegmentPayload($after, 0xE2))->toStartWith("ICC_PROFILE\0")
        ->and(jpegSegmentPayload($after, 0xEE))->toStartWith('Adobe')
        ->and(jpegSegmentPayload($after, 0xE0))->toStartWith("JFIF\0")
        ->and($after)->not->toContain('Seef Mall')
        ->and($after)->not->toContain('c2pa');
});

it('keeps only colour and transparency chunks of an over-budget PNG and WebP', function (): void {
    config(['uploads.max_megapixels' => 0]);
    $png = storeLocalImage('bomb.png', pngWithMetadata(1, pngChunk('tIME', "\x07\xEA\x0A\x1A\x0C\x00\x00").pngChunk('caBX', 'c2pa manifest').pngChunk('prVt', 'Seef Mall').pngChunk('gAMA', pack('N', 45455)).pngChunk('pHYs', pack('NNC', 2835, 2835, 1))));
    $webp = storeLocalImage('bomb.webp', webpWithMetadata(30, 20, 1, webpChunk('ICCP', 'profile!').webpChunk('C2PA', 'c2pa manifest')));

    ImageProcessor::processImage($png, null, null, false);
    ImageProcessor::processImage($webp, null, null, false);

    $pngBytes = (string) Storage::disk('local')->get($png->path);
    $webpBytes = (string) Storage::disk('local')->get($webp->path);

    expect(pngChunkTypes($pngBytes))->not->toContain('tIME', 'caBX', 'prVt')
        ->and(pngChunkTypes($pngBytes))->toContain('IHDR', 'gAMA', 'pHYs', 'IDAT', 'IEND')
        ->and($pngBytes)->not->toContain('Seef Mall')
        ->and(webpChunkTypes($webpBytes))->not->toContain('C2PA')
        ->and(webpChunkTypes($webpBytes))->toContain('VP8X', 'ICCP')
        ->and($webpBytes)->not->toContain('c2pa');
});

it('strips without decoding when memory cannot hold the decoded image', function (): void {
    $bytes = jpegWithMetadata(3000, 3000, 6);
    $file = storeLocalImage('huge.jpg', $bytes);
    $limit = ini_get('memory_limit');

    // 9 MP needs about 72 MB to decode and rotate; leave far less than that free.
    ini_set('memory_limit', (string) (memory_get_usage() + (40 * 1024 * 1024)));

    try {
        ImageProcessor::processImage($file, null, null, false);
    } finally {
        ini_set('memory_limit', (string) $limit);
    }

    $after = (string) Storage::disk('local')->get($file->path);

    expect(jpegScanData($after))->toBe(jpegScanData($bytes))
        ->and($after)->not->toContain('Seef Mall')
        ->and(exif_read_data(Storage::disk('local')->path($file->path))['Orientation'])->toBe(6);

    expectOnlyJpegOrientation($after, 6);
});

// 5 is the transpose (row 0 on the left), 7 the transverse (row 0 on the right, column 0 at the bottom).
it('applies EXIF orientation', function (int $orientation, array $size, array $corners): void {
    $file = storeLocalImage("o{$orientation}.jpg", quadrantJpeg($orientation));

    ImageProcessor::processImage($file, null, null, false);

    $image = imagecreatefromjpeg(Storage::disk('local')->path($file->path));
    [$width, $height] = [imagesx($image), imagesy($image)];

    expect([$width, $height])->toBe($size)
        ->and([
            quadrantName($image, 3, 3),
            quadrantName($image, $width - 4, 3),
            quadrantName($image, 3, $height - 4),
            quadrantName($image, $width - 4, $height - 4),
        ])->toBe($corners);
})->with([
    '1 normal' => [1, [40, 20], ['TL', 'TR', 'BL', 'BR']],
    '2 mirror horizontal' => [2, [40, 20], ['TR', 'TL', 'BR', 'BL']],
    '3 rotate 180' => [3, [40, 20], ['BR', 'BL', 'TR', 'TL']],
    '4 mirror vertical' => [4, [40, 20], ['BL', 'BR', 'TL', 'TR']],
    '5 transpose' => [5, [20, 40], ['TL', 'BL', 'TR', 'BR']],
    '6 rotate 90 clockwise' => [6, [20, 40], ['BL', 'TL', 'BR', 'TR']],
    '7 transverse' => [7, [20, 40], ['BR', 'TR', 'BL', 'TL']],
    '8 rotate 90 counter-clockwise' => [8, [20, 40], ['TR', 'BR', 'TL', 'BL']],
]);

it('keeps a private file private and leaves no temp file behind', function (bool $overBudget): void {
    if ($overBudget) {
        config(['uploads.max_megapixels' => 0]);
    }

    $file = storeLocalImage('private.jpg', jpegWithMetadata());
    $path = Storage::disk('local')->path($file->path);
    chmod($path, 0600);

    ImageProcessor::processImage($file, null, null, false);
    clearstatcache();

    expect(fileperms($path) & 0777)->toBe(0600)
        ->and(Storage::disk('local')->files('uploads/image/token'))->toBe(['uploads/image/token/private.jpg']);
})->with(['decoded' => false, 'over budget' => true]);

it('refuses a JPEG it cannot decode, so its metadata is never stored', function (): void {
    // A JPEG header (SOI, EXIF, SOF0) with no image data: getimagesize() reads it, GD cannot decode it.
    $path = tempnam(sys_get_temp_dir(), 'broken');
    file_put_contents($path, "\xFF\xD8"
        ."\xFF\xE1".pack('n', 8 + mb_strlen(metadataTiff(1), '8bit'))."Exif\0\0".metadataTiff(1)
        ."\xFF\xC0".pack('nCnnC', 11, 8, 20, 40, 1)."\x01\x11\x00"
        ."\xFF\xD9");

    actingAs(User::factory()->create());

    try {
        post(route('upload'), ['type' => 'image', 'file' => new UploadedFile($path, 'broken.jpg', 'image/jpeg', null, true)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    } finally {
        Illuminate\Support\Facades\File::delete($path);
    }

    expect(TemporaryFile::query()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('uploads');
});

describe('through the upload endpoint', function (): void {
    beforeEach(function (): void {
        actingAs(User::factory()->create());
    });

    it('strips the request file before it reaches staging storage', function (): void {
        $upload = UploadedFile::fake()->createWithContent('leak.jpg', jpegWithMetadata());

        post(route('upload'), ['type' => 'image', 'file' => $upload])->assertCreated();

        // PHP deletes its own request temp file even after a fatal error, so stripping it in
        // place means no unstripped original can be left in staging storage.
        expectNoJpegMetadata((string) $upload->getRealPath());
    });

    it('stages a stripped JPEG, PNG and WebP', function (string $name, string $bytes): void {
        $token = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent($name, $bytes),
        ])->assertCreated()->json('file_token');

        $staged = (string) Storage::disk('local')->get("uploads/tmp/{$token}/{$name}");

        expect($staged)->not->toContain("Exif\0\0")
            ->and($staged)->not->toContain('GPSLatitude')
            ->and($staged)->not->toContain('Manama')
            ->and(imagecreatefromstring($staged))->toBeInstanceOf(GdImage::class);
    })->with([
        'jpeg' => fn (): array => ['photo.jpg', jpegWithMetadata()],
        'png' => fn (): array => ['plan.png', pngWithMetadata()],
        'webp' => fn (): array => ['site.webp', webpWithMetadata()],
    ]);

    it('applies the orientation to the staged file and leaves nothing else in staging', function (): void {
        $token = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', jpegWithMetadata(40, 20, 6)),
        ])->assertCreated()->json('file_token');

        $path = Storage::disk('local')->path("uploads/tmp/{$token}/photo.jpg");

        expectNoJpegMetadata($path);
        expect(array_slice((array) getimagesize($path), 0, 2))->toBe([20, 40])
            ->and(Storage::disk('local')->allFiles('uploads'))->toBe(["uploads/tmp/{$token}/photo.jpg"]);
    });

    it('serves a stripped preview of the staged file', function (): void {
        $token = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', jpegWithMetadata()),
        ])->assertCreated()->json('file_token');

        $served = $this->get(TemporaryFile::query()->where('folder', $token)->sole()->previewUrl())->assertOk()->streamedContent();

        expect($served)->not->toContain("Exif\0\0")->not->toContain('Seef Mall')->not->toContain('http://ns.adobe.com/xap/1.0/');
    });

    it('strips an over-budget upload byte by byte and logs a warning', function (): void {
        Log::spy();
        config(['uploads.max_megapixels' => 0]);
        $bytes = jpegWithMetadata(40, 20, 6);

        $token = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', $bytes),
        ])->assertCreated()->json('file_token');

        $staged = (string) Storage::disk('local')->get("uploads/tmp/{$token}/photo.jpg");

        expect(jpegScanData($staged))->toBe(jpegScanData($bytes))
            ->and($staged)->not->toContain('Seef Mall')
            ->and($staged)->not->toContain('http://ns.adobe.com/xap/1.0/')
            ->and($staged)->not->toContain('Photoshop 3.0');

        expectOnlyJpegOrientation($staged, 6);

        Log::shouldHaveReceived('warning')->once();
    });

    it('never stages a truncated image with its metadata', function (string $name, string $bytes): void {
        $truncated = mb_substr($bytes, 0, (int) (mb_strlen($bytes, '8bit') * 0.75), '8bit');

        $response = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent($name, $truncated),
        ]);

        expect($response->status())->toBeIn([201, 422]);

        if ($response->status() === 422) {
            expect(TemporaryFile::query()->count())->toBe(0);
            Storage::disk('local')->assertDirectoryEmpty('uploads');

            return;
        }

        $staged = (string) Storage::disk('local')->get('uploads/tmp/'.$response->json('file_token')."/{$name}");

        expect($staged)->not->toContain("Exif\0\0")
            ->and($staged)->not->toContain('GPSLatitude')
            ->and($staged)->not->toContain('Seef Mall')
            ->and($staged)->not->toContain('Manama')
            ->and($staged)->not->toContain('xmpmeta');
    })->with([
        'jpeg' => fn (): array => ['photo.jpg', jpegWithMetadata(400, 300)],
        'png' => fn (): array => ['plan.png', pngWithMetadata()],
        'webp' => fn (): array => ['site.webp', webpWithMetadata()],
    ]);

    it('promotes an editor image from the stripped staged file', function (): void {
        $token = post(route('upload'), [
            'type' => 'editor',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', jpegWithMetadata(40, 20, 6)),
        ])->assertCreated()->json('file_token');

        $html = HtmlContent::promoteImagesInHtml('<p><img src="http://localhost/files/staged/'.$token.'/photo.jpg"></p>', 'editor', auth()->id());

        expect($html)->toContain("uploads/editor/{$token}/photo.jpg");

        $path = Storage::disk('public')->path("uploads/editor/{$token}/photo.jpg");

        expectNoJpegMetadata($path);
        expect(array_slice((array) getimagesize($path), 0, 2))->toBe([20, 40]);
    });

    it('promotes to every disk from the stripped staged file', function (): void {
        $token = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', jpegWithMetadata()),
        ])->assertCreated()->json('file_token');

        $references = FileStore::promote($token, 'image', auth()->id(), ['public', 'local']);

        expect($references)->toHaveCount(2);

        foreach ($references as $reference) {
            $stored = StoredFile::parse($reference);

            expect($stored)->toBeInstanceOf(StoredFile::class);
            expectNoJpegMetadata($stored->filesystem()->path($stored->path));
        }
    });

    it('reports the stripped size, not the uploaded size', function (): void {
        $bytes = jpegWithMetadata();
        $response = post(route('upload'), [
            'type' => 'image',
            'file' => UploadedFile::fake()->createWithContent('photo.jpg', $bytes),
        ])->assertCreated();

        $token = $response->json('file_token');

        expect($response->json('size'))->toBe(Storage::disk('local')->size("uploads/tmp/{$token}/photo.jpg"));
    });
});

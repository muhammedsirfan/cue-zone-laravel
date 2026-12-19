<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use finfo;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Image\Image;
use Spatie\ImageOptimizer\OptimizerChainFactory;
use Throwable;

/**
 * Image manipulation for uploaded files: stripping metadata, downscaling to the
 * configured bounds and running the optimizer chain, in place.
 *
 * Every JPEG, PNG and WebP is re-encoded with GD, which writes no EXIF, XMP,
 * IPTC or GPS data, after its EXIF orientation has been applied to the pixels.
 * The optimizer binaries are optional, so stripping must not depend on them.
 * GD also drops ICC profiles, so a wide-gamut photo can shift colour slightly,
 * and its own `CREATOR: gd-jpeg` comment is cut from the JPEG it writes.
 *
 * An image too large to decode within the pixel ceiling or the free memory (a
 * decompression bomb among them) is never decoded: only an allowlist of segments
 * and chunks survives, byte by byte, and its EXIF is replaced by a minimal one
 * holding the orientation alone, so a viewer still turns it upright.
 * A JPEG is cut after its first EOI, so an appended picture (a motion photo's
 * video, an MPF preview) goes with its own metadata.
 *
 * GIF keeps its comment and XMP extensions: re-encoding it would drop every
 * frame but the first.
 *
 * Remote disks have no local path for the image libraries to work on, so
 * {@see self::processImage()} pulls the file down to a temp path, edits it
 * there and writes it back.
 */
final class ImageProcessor
{
    /**
     * Names writeAtomically()'s temp files. The leading dot keeps it out of reach of
     * Str::slug(), so no stored upload can carry it.
     */
    public const string TEMPORARY_PREFIX = '.imgstrip_';

    /** No quality setting existed before; 85 keeps photo detail at a reasonable size. */
    private const int LOSSY_QUALITY = 85;

    /**
     * Decoding takes about 6 bytes a pixel (GD's 4 plus the native decoder's own
     * buffers), and rotating or resampling holds a second copy.
     */
    private const int DECODE_BYTES_PER_PIXEL = 6;

    private const int TRANSFORM_BYTES_PER_PIXEL = 12;

    /** More markers or chunks than any real image has: a file built to be slow or large to walk. */
    private const int MAX_STRUCTURE_ITEMS = 4096;

    private const int MEMORY_HEADROOM = 16 * 1024 * 1024;

    /** Metadata sits in the first segments or chunks; walking further only feeds a crafted file. */
    private const int MAX_SEGMENTS_FOR_ORIENTATION = 1024;

    private const array IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/x-ms-bmp', 'image/avif'];

    private const array STRIPPED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /** Byte-path JPEG APP segments that survive, by marker: what a decoder needs to show the colours as they were. */
    private const array JPEG_KEPT_APP_PREFIXES = [0xE0 => "JFIF\0", 0xE2 => "ICC_PROFILE\0", 0xEE => 'Adobe'];

    /** The segments a decoder needs: SOFn, DHT, DAC, SOS, DQT, DNL and DRI. Everything else is dropped. */
    private const array JPEG_KEPT_SEGMENTS = [0xC0, 0xC1, 0xC2, 0xC3, 0xC4, 0xC5, 0xC6, 0xC7, 0xC9, 0xCA, 0xCB, 0xCC, 0xCD, 0xCE, 0xCF, 0xDA, 0xDB, 0xDC, 0xDD];

    private const array PNG_KEPT_CHUNKS = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'bKGD', 'tRNS', 'pHYs'];

    private const array WEBP_KEPT_CHUNKS = ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ANIM', 'ANMF', 'ICCP'];

    /**
     * Strip metadata from, downscale and/or compress a stored image in place.
     *
     * Works on any disk: a file that has no local path is pulled down to a temp
     * file, processed, and written back — so pointing uploads at S3 no longer
     * silently disables resizing and optimization.
     *
     * @throws ValidationException when a JPEG, PNG or WebP cannot be read, so its metadata cannot be removed
     */
    public static function processImage(StoredFile $file, ?int $maxWidth = null, ?int $maxHeight = null, bool $optimize = true): void
    {
        if (! $file->exists()) {
            return;
        }

        self::withLocalCopy($file, function (string $absolutePath) use ($file, $maxWidth, $maxHeight, $optimize): void {
            self::processLocalFile($absolutePath, $maxWidth, $maxHeight, $optimize, pathinfo($file->path, PATHINFO_EXTENSION));
        });
    }

    /**
     * Process a file at a local path, such as a request's upload temp file, whose
     * name may have no extension: the format is read from the content, and
     * `$extension` only tells the downscaler of other formats what to write.
     *
     * Stripping the request's temp file before it is stored means a fatal error
     * mid-way leaves no unstripped copy behind: PHP deletes that file itself.
     *
     * @throws ValidationException when a JPEG, PNG or WebP cannot be read, so its metadata cannot be removed
     */
    public static function processLocalFile(string $absolutePath, ?int $maxWidth = null, ?int $maxHeight = null, bool $optimize = true, string $extension = ''): void
    {
        if (! is_file($absolutePath)) {
            return;
        }

        $size = @getimagesize($absolutePath);

        if ($size === false) {
            // Content that sniffs as one of these but has no header to read could still carry metadata.
            if (in_array(new finfo(FILEINFO_MIME_TYPE)->file($absolutePath), ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw self::unprocessable();
            }
        } elseif (in_array($size[2], self::STRIPPED_TYPES, true)) {
            if (! self::stripImage($absolutePath, $size[0], $size[1], $size[2], $maxWidth, $maxHeight)) {
                return;
            }
        } elseif (($size[0] * $size[1]) > self::decodablePixels((int) filesize($absolutePath), self::TRANSFORM_BYTES_PER_PIXEL)) {
            // A GIF (or other) bomb: `max:` caps BYTES, and not every upload type can carry
            // the `dimensions` rule. Leave it undecoded.
            return;
        } else {
            self::downscaleImage($absolutePath, $maxWidth, $maxHeight, $extension);
        }

        if ($optimize) {
            OptimizerChainFactory::create()->optimize($absolutePath);
        }
    }

    /**
     * Whether a stored file's CONTENT is an image. The name says nothing: text
     * called `x.jpg` is not one, and a real image may have no extension at all.
     */
    public static function isImage(StoredFile $file): bool
    {
        $stream = $file->filesystem()->readStream($file->path);

        if (! is_resource($stream)) {
            return false;
        }

        $head = (string) stream_get_contents($stream, 8192);
        fclose($stream);

        return in_array(new finfo(FILEINFO_MIME_TYPE)->buffer($head), self::IMAGE_MIMES, true);
    }

    /**
     * Re-encode a JPEG, PNG or WebP without metadata, or, when it is too large to
     * decode safely, cut the metadata out byte by byte. Returns false for the latter,
     * which must not reach the optimizers (they decode).
     */
    private static function stripImage(string $absolutePath, int $width, int $height, int $type, ?int $maxWidth, ?int $maxHeight): bool
    {
        $bytes = (string) file_get_contents($absolutePath);
        $orientation = self::exifOrientation($bytes, $type);
        [$orientedWidth, $orientedHeight] = $orientation >= 5 ? [$height, $width] : [$width, $height];
        $transforms = in_array($orientation, [3, 5, 6, 7, 8], true)
            || ($maxWidth !== null && $orientedWidth > $maxWidth)
            || ($maxHeight !== null && $orientedHeight > $maxHeight);
        $bytesPerPixel = $transforms ? self::TRANSFORM_BYTES_PER_PIXEL : self::DECODE_BYTES_PER_PIXEL;

        if (($width * $height) > self::decodablePixels(mb_strlen($bytes, '8bit'), $bytesPerPixel)) {
            Log::warning('Image metadata stripped without decoding: too large to decode safely.', [
                'mime' => image_type_to_mime_type($type),
                'pixels' => $width * $height,
            ]);

            $stripped = self::stripWithoutDecoding($bytes, $type, $orientation);
            unset($bytes);
            self::writeAtomically($absolutePath, static fn (string $temporaryPath): bool => file_put_contents($temporaryPath, $stripped) !== false);

            return false;
        }

        self::reencodeWithoutMetadata($absolutePath, $bytes, $type, $orientation, $maxWidth, $maxHeight);

        return true;
    }

    /**
     * The most pixels that can be decoded safely: the `max_megapixels` ceiling,
     * lowered to what the memory still free can hold.
     */
    private static function decodablePixels(int $fileBytes, int $bytesPerPixel): int
    {
        $ceiling = (int) config('uploads.max_megapixels', 50) * 1_000_000;
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        if ($limit <= 0) {
            return $ceiling;
        }

        // The file's bytes stay in memory while it decodes.
        $free = $limit - memory_get_usage() - (2 * $fileBytes) - self::MEMORY_HEADROOM;

        return max(0, min($ceiling, intdiv($free, $bytesPerPixel)));
    }

    private static function reencodeWithoutMetadata(string $absolutePath, string $bytes, int $type, int $orientation, ?int $maxWidth, ?int $maxHeight): void
    {
        $image = self::decode($bytes);
        $lossless = $type === IMAGETYPE_WEBP && self::firstChunk($bytes, 12, 'VP8L', riff: true) !== null;
        unset($bytes);
        $image = self::fitWithin(self::applyOrientation($image, $orientation), $maxWidth, $maxHeight);

        self::writeAtomically($absolutePath, static fn (string $temporaryPath): bool => match ($type) {
            // GD adds its own `CREATOR: gd-jpeg` comment; the byte stripper cuts it.
            IMAGETYPE_JPEG => imagejpeg($image, $temporaryPath, self::LOSSY_QUALITY)
                && file_put_contents($temporaryPath, self::stripJpeg((string) file_get_contents($temporaryPath))) !== false,
            IMAGETYPE_PNG => imagepng($image, $temporaryPath),
            default => imagepalettetotruecolor($image)
                && imagewebp($image, $temporaryPath, $lossless ? IMG_WEBP_LOSSLESS : self::LOSSY_QUALITY),
        });
    }

    /**
     * Write through a temp file in the same directory, then rename it over the
     * original. The temp file is created exclusively (a name clash is retried) and
     * chmod 0600 before any data is written, so the bytes are never readable by
     * others; it takes the original's mode before the rename.
     *
     * @param  callable(string): bool  $write
     */
    private static function writeAtomically(string $absolutePath, callable $write): void
    {
        $temporaryPath = self::createTemporaryFile(dirname($absolutePath));

        try {
            if (! $write($temporaryPath) || ! chmod($temporaryPath, fileperms($absolutePath) & 0777) || ! rename($temporaryPath, $absolutePath)) {
                throw self::unprocessable();
            }
        } finally {
            if (is_file($temporaryPath)) {
                File::delete($temporaryPath);
            }
        }
    }

    /**
     * Exclusively create an empty file named with TEMPORARY_PREFIX, chmod it 0600
     * before anything is written to it, and return its path.
     */
    private static function createTemporaryFile(string $directory): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $path = $directory.'/'.self::TEMPORARY_PREFIX.Str::random(16);
            $handle = @fopen($path, 'x');

            if ($handle === false) {
                continue;
            }

            fclose($handle);

            if (! chmod($path, 0600)) {
                File::delete($path);

                throw self::unprocessable();
            }

            return $path;
        }

        throw self::unprocessable();
    }

    /**
     * Fails closed: a JPEG, PNG or WebP GD cannot read (corrupt, or an animated
     * WebP) would otherwise be stored with its metadata intact.
     */
    private static function decode(string $bytes): GdImage
    {
        try {
            $image = @imagecreatefromstring($bytes);
        } catch (Throwable) {
            $image = false;
        }

        if (! $image instanceof GdImage) {
            throw self::unprocessable();
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private static function unprocessable(): ValidationException
    {
        return ValidationException::withMessages(['file' => 'This image could not be read. Try another image.']);
    }

    /** Turn the pixels the way the EXIF orientation (1–8, CIPA DC-008) says a viewer should. */
    private static function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        if ($orientation < 2 || $orientation > 8) {
            return $image;
        }

        imagepalettetotruecolor($image);

        // imagerotate() turns counter-clockwise, so 270 is a quarter turn clockwise.
        // 5 (transpose) and 7 (transverse) are a quarter turn followed by a mirror.
        [$angle, $flip] = match ($orientation) {
            2 => [0, IMG_FLIP_HORIZONTAL],
            3 => [180, null],
            4 => [0, IMG_FLIP_VERTICAL],
            5 => [270, IMG_FLIP_HORIZONTAL],
            6 => [270, null],
            7 => [90, IMG_FLIP_HORIZONTAL],
            default => [90, null],
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);

            if (! $rotated instanceof GdImage) {
                throw self::unprocessable();
            }

            $image = $rotated;
        }

        if ($flip !== null) {
            imageflip($image, $flip);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** Shrink to fit the box, measured after orientation, preserving aspect ratio. */
    private static function fitWithin(GdImage $image, ?int $maxWidth, ?int $maxHeight): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $scale = min(
            $maxWidth !== null ? $maxWidth / $width : 1.0,
            $maxHeight !== null ? $maxHeight / $height : 1.0,
            1.0,
        );

        if ($scale >= 1.0) {
            return $image;
        }

        $resized = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagefill($resized, 0, 0, (int) imagecolorallocatealpha($resized, 0, 0, 0, 127));
        imagecopyresampled($resized, $image, 0, 0, 0, 0, imagesx($resized), imagesy($resized), $width, $height);

        return $resized;
    }

    /**
     * The EXIF orientation of a JPEG (APP1), PNG (`eXIf`) or WebP (`EXIF`), read
     * from the bytes so it works without ext-exif and for all three formats.
     * Every parser below is byte-based and bounded: these bytes are hostile.
     */
    private static function exifOrientation(string $bytes, int $type): int
    {
        $tiff = match ($type) {
            IMAGETYPE_JPEG => self::jpegExif($bytes),
            IMAGETYPE_PNG => self::firstChunk($bytes, 8, 'eXIf', riff: false),
            default => self::firstChunk($bytes, 12, 'EXIF', riff: true),
        };

        if ($tiff === null) {
            return 1;
        }

        if (str_starts_with($tiff, "Exif\0\0")) {
            $tiff = mb_substr($tiff, 6, null, '8bit');
        }

        return self::tiffOrientation($tiff);
    }

    /** The first APP1 EXIF payload before the first frame or scan header. */
    private static function jpegExif(string $bytes): ?string
    {
        $length = mb_strlen($bytes, '8bit');
        $offset = 2;

        for ($walked = 0; $walked < self::MAX_SEGMENTS_FOR_ORIENTATION && $offset + 4 <= $length && $bytes[$offset] === "\xFF"; $walked++) {
            $marker = ord($bytes[$offset + 1]);

            if ($marker === 0xDA || $marker === 0xD9 || ($marker >= 0xC0 && $marker <= 0xCF && ! in_array($marker, [0xC4, 0xC8, 0xCC], true))) {
                return null;
            }

            $end = $offset + 2 + (int) unpack('n', $bytes, $offset + 2)[1];

            if ($end > $length || $end < $offset + 4) {
                return null;
            }

            if ($marker === 0xE1 && $end - $offset >= 10 && substr_compare($bytes, "Exif\0\0", $offset + 4, 6) === 0) {
                return mb_substr($bytes, $offset + 4, $end - $offset - 4, '8bit');
            }

            $offset = $end;
        }

        return null;
    }

    /** The data of the first chunk of a type in a PNG (length first) or RIFF (type first) stream. */
    private static function firstChunk(string $bytes, int $offset, string $wanted, bool $riff): ?string
    {
        $length = mb_strlen($bytes, '8bit');

        for ($walked = 0; $walked < self::MAX_SEGMENTS_FOR_ORIENTATION && $offset + 8 <= $length; $walked++) {
            if ($riff) {
                $type = mb_substr($bytes, $offset, 4, '8bit');
                $size = (int) unpack('V', $bytes, $offset + 4)[1];
                $next = $offset + 8 + $size + ($size % 2);
            } else {
                $type = mb_substr($bytes, $offset + 4, 4, '8bit');
                $size = (int) unpack('N', $bytes, $offset)[1];
                $next = $offset + 12 + $size;
            }

            if ($offset + 8 + $size > $length) {
                return null;
            }

            if ($type === $wanted) {
                return mb_substr($bytes, $offset + 8, $size, '8bit');
            }

            $offset = $next;
        }

        return null;
    }

    /** Tag 0x0112 of IFD0 in a TIFF block, or 1 when it is missing or malformed. */
    private static function tiffOrientation(string $tiff): int
    {
        $length = mb_strlen($tiff, '8bit');
        $order = mb_substr($tiff, 0, 2, '8bit');

        if ($length < 8 || ($order !== 'II' && $order !== 'MM')) {
            return 1;
        }

        [$short, $long] = $order === 'II' ? ['v', 'V'] : ['n', 'N'];
        $ifd = (int) unpack($long, $tiff, 4)[1];

        if ($ifd + 2 > $length) {
            return 1;
        }

        $entries = min((int) unpack($short, $tiff, $ifd)[1], intdiv($length - $ifd - 2, 12));

        for ($entry = 0; $entry < $entries; $entry++) {
            $at = $ifd + 2 + ($entry * 12);

            if ((int) unpack($short, $tiff, $at)[1] === 0x0112) {
                return (int) unpack($short, $tiff, $at + 8)[1];
            }
        }

        return 1;
    }

    /**
     * Cut the metadata out of an image without decoding it, in one pass that
     * appends the kept slices to a single output string. A sideways orientation
     * is written back as an EXIF holding that tag alone.
     *
     * @throws ValidationException when the structure is broken or built to be expensive to walk
     */
    private static function stripWithoutDecoding(string $bytes, int $type, int $orientation): string
    {
        $tiff = $orientation >= 2 && $orientation <= 8 ? self::orientationTiff($orientation) : '';

        return match ($type) {
            IMAGETYPE_JPEG => self::stripJpeg($bytes, $tiff),
            IMAGETYPE_PNG => self::stripPng($bytes, $tiff),
            default => self::stripWebp($bytes, $tiff),
        };
    }

    /** A little-endian TIFF block whose only tag is the orientation. */
    private static function orientationTiff(int $orientation): string
    {
        return 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, $orientation)."\0\0".pack('V', 0);
    }

    /**
     * Keeps the JFIF, ICC profile and Adobe APP segments and every non-APP
     * segment except COM, and everything up to the first EOI; `$tiff`, when given,
     * goes in a fresh APP1 ahead of the first other segment.
     */
    private static function stripJpeg(string $bytes, string $tiff = ''): string
    {
        $length = mb_strlen($bytes, '8bit');

        if (! str_starts_with($bytes, "\xFF\xD8")) {
            throw self::unprocessable();
        }

        $output = "\xFF\xD8";
        $pending = $tiff === '' ? '' : "\xFF\xE1".pack('n', 8 + mb_strlen($tiff, '8bit'))."Exif\0\0".$tiff;
        $offset = 2;
        $markers = 0;

        while ($offset + 1 < $length) {
            if ($bytes[$offset] !== "\xFF") {
                throw self::unprocessable();
            }

            $marker = ord($bytes[$offset + 1]);

            // Fill bytes before a marker.
            if ($marker === 0xFF) {
                $offset++;

                continue;
            }

            if (++$markers > self::MAX_STRUCTURE_ITEMS) {
                throw self::unprocessable();
            }

            if ($marker === 0xD9) {
                return $output."\xFF\xD9";
            }

            if (($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
                $output .= mb_substr($bytes, $offset, 2, '8bit');
                $offset += 2;

                continue;
            }

            if ($offset + 4 > $length) {
                throw self::unprocessable();
            }

            $end = $offset + 2 + (int) unpack('n', $bytes, $offset + 2)[1];

            if ($end > $length || $end < $offset + 4) {
                throw self::unprocessable();
            }

            if (self::keepsJpegSegment($bytes, $marker, $offset + 4)) {
                // JFIF must stay first; every other kept segment follows the orientation.
                if ($marker !== 0xE0) {
                    $output .= $pending;
                    $pending = '';
                }

                $output .= mb_substr($bytes, $offset, $end - $offset, '8bit');
            }

            $offset = $end;

            if ($marker === 0xDA) {
                $dataEnd = self::entropyDataEnd($bytes, $offset, $length);
                $output .= mb_substr($bytes, $offset, $dataEnd - $offset, '8bit');
                $offset = $dataEnd;
            }
        }

        return $output;
    }

    private static function keepsJpegSegment(string $bytes, int $marker, int $payload): bool
    {
        if ($marker < 0xE0 || $marker > 0xEF) {
            return in_array($marker, self::JPEG_KEPT_SEGMENTS, true);
        }

        $prefix = self::JPEG_KEPT_APP_PREFIXES[$marker] ?? null;

        return $prefix !== null && substr_compare($bytes, $prefix, $payload, mb_strlen($prefix, '8bit')) === 0;
    }

    /**
     * Where a scan's entropy-coded data ends: at the first 0xFF that is not a
     * stuffed 0xFF00, a restart marker 0xFFD0–D7 or a fill byte.
     */
    private static function entropyDataEnd(string $bytes, int $offset, int $length): int
    {
        // strcspn() scans only from the offset; mb_strpos() costs the whole string on every call.
        while (($at = $offset + strcspn($bytes, "\xFF", $offset)) + 1 < $length) {
            $next = ord($bytes[$at + 1]);

            if ($next === 0x00 || ($next >= 0xD0 && $next <= 0xD7)) {
                $offset = $at + 2;
            } elseif ($next === 0xFF) {
                $offset = $at + 1;
            } else {
                return $at;
            }
        }

        return $length;
    }

    /** Keeps the critical and colour chunks; `$tiff`, when given, goes in an `eXIf` chunk ahead of the first IDAT. */
    private static function stripPng(string $bytes, string $tiff = ''): string
    {
        $length = mb_strlen($bytes, '8bit');

        if (! str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            throw self::unprocessable();
        }

        $output = mb_substr($bytes, 0, 8, '8bit');
        $pending = $tiff === '' ? '' : pack('N', mb_strlen($tiff, '8bit')).'eXIf'.$tiff.pack('N', crc32('eXIf'.$tiff));
        $offset = 8;

        for ($chunks = 1; $offset + 12 <= $length; $chunks++) {
            if ($chunks > self::MAX_STRUCTURE_ITEMS) {
                throw self::unprocessable();
            }

            $end = $offset + 12 + (int) unpack('N', $bytes, $offset)[1];
            $type = mb_substr($bytes, $offset + 4, 4, '8bit');

            if ($end > $length) {
                throw self::unprocessable();
            }

            if (in_array($type, self::PNG_KEPT_CHUNKS, true)) {
                if ($type === 'IDAT') {
                    $output .= $pending;
                    $pending = '';
                }

                $output .= mb_substr($bytes, $offset, $end - $offset, '8bit');
            }

            $offset = $end;

            // Anything after IEND is not part of the image.
            if ($type === 'IEND') {
                break;
            }
        }

        return $output;
    }

    /** Keeps the image, alpha, animation and ICC chunks; `$tiff`, when given, goes in a closing `EXIF` chunk the VP8X flags announce. */
    private static function stripWebp(string $bytes, string $tiff = ''): string
    {
        if (! str_starts_with($bytes, 'RIFF') || mb_substr($bytes, 8, 4, '8bit') !== 'WEBP') {
            throw self::unprocessable();
        }

        // Bytes past the RIFF size are not part of the image.
        $length = min(mb_strlen($bytes, '8bit'), 8 + (int) unpack('V', $bytes, 4)[1]);
        $body = '';
        $extended = false;
        $offset = 12;

        for ($chunks = 1; $offset + 8 <= $length; $chunks++) {
            if ($chunks > self::MAX_STRUCTURE_ITEMS) {
                throw self::unprocessable();
            }

            $type = mb_substr($bytes, $offset, 4, '8bit');
            $size = (int) unpack('V', $bytes, $offset + 4)[1];

            if ($offset + 8 + $size > $length) {
                throw self::unprocessable();
            }

            $end = min($offset + 8 + $size + ($size % 2), $length);

            if (in_array($type, self::WEBP_KEPT_CHUNKS, true)) {
                $chunk = mb_substr($bytes, $offset, $end - $offset, '8bit');

                if ($type === 'VP8X' && $size >= 1) {
                    // Clear the EXIF (0x08) and XMP (0x04) flags that announced the dropped chunks; EXIF returns with the orientation.
                    $chunk[8] = chr((ord($chunk[8]) & ~0x0C) | ($tiff === '' ? 0 : 0x08));
                    $extended = true;
                }

                $body .= $chunk;
            }

            $offset = $end;
        }

        // Without a VP8X no viewer reads an EXIF chunk, so the orientation had no effect to keep.
        if ($extended && $tiff !== '') {
            // A last kept chunk cut off before its pad byte would leave EXIF at an odd offset.
            if (mb_strlen($body, '8bit') % 2 === 1) {
                $body .= "\0";
            }

            $body .= 'EXIF'.pack('V', mb_strlen($tiff, '8bit')).$tiff;
        }

        return 'RIFF'.pack('V', 4 + mb_strlen($body, '8bit')).'WEBP'.$body;
    }

    /**
     * Shrink an image on disk so it fits within the given box, preserving aspect
     * ratio. Images already inside the box (or with no bound set) are untouched.
     */
    private static function downscaleImage(string $absolutePath, ?int $maxWidth, ?int $maxHeight, string $extension): void
    {
        if ($maxWidth === null && $maxHeight === null) {
            return;
        }

        $dimensions = @getimagesize($absolutePath);

        if ($dimensions === false) {
            return;
        }

        [$width, $height] = $dimensions;

        if ($width <= 0 || $height <= 0) {
            return;
        }

        $scale = min(
            $maxWidth !== null ? $maxWidth / $width : 1.0,
            $maxHeight !== null ? $maxHeight / $height : 1.0,
            1.0,
        );

        if ($scale >= 1.0) {
            return;
        }

        // Setting the width preserves the aspect ratio by default, so the
        // resulting height also fits within `$maxHeight`.
        $image = Image::load($absolutePath)->width((int) round($width * $scale));

        // A request temp file has no extension to tell the encoder what to write.
        if (pathinfo($absolutePath, PATHINFO_EXTENSION) === '' && in_array(mb_strtolower($extension), ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)) {
            $image->format(mb_strtolower($extension));
        }

        $image->save($absolutePath);
    }

    /**
     * Run a callback against a real local path for a stored file, writing the
     * result back when the file does not live on a local disk.
     *
     * @param  callable(string): void  $callback
     */
    private static function withLocalCopy(StoredFile $file, callable $callback): void
    {
        $disk = $file->filesystem();

        // Not `method_exists($disk, 'path')`: FilesystemAdapter::path() is
        // defined for EVERY driver — on S3 it returns a bucket key, not a file
        // on disk — so that test is always true and would silently skip
        // processing for remote disks instead of pulling the file down.
        if (self::isLocalDisk($file->disk)) {
            $absolutePath = $disk->path($file->path);

            if (is_file($absolutePath)) {
                $callback($absolutePath);
            }

            return;
        }

        // Not tempnam(): it creates the file it reserves, and appending an
        // extension then writes to a DIFFERENT path — so the reserved one was
        // never written to and never cleaned up, leaking a file per image.
        $temporaryPath = sys_get_temp_dir()
            .'/upload_'.Str::uuid()->toString()
            .'.'.pathinfo($file->path, PATHINFO_EXTENSION);

        try {
            File::put($temporaryPath, $disk->get($file->path));
            $callback($temporaryPath);
            $disk->put($file->path, File::get($temporaryPath), [
                'visibility' => StoredFile::isPublicDisk($file->disk) ? 'public' : 'private',
            ]);
        } finally {
            File::delete($temporaryPath);
        }
    }

    private static function isLocalDisk(string $disk): bool
    {
        return config("filesystems.disks.{$disk}.driver") === 'local';
    }
}

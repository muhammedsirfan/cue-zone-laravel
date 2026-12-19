<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Support\Uploads\FileStore;
use App\Support\Uploads\HtmlContent;
use App\Support\Uploads\ImageProcessor;
use App\Support\Uploads\StoredFile;

/**
 * Facade over the async direct-upload pipeline: files are staged on the private
 * temp disk by `POST /api/upload` and promoted to their permanent home here when
 * the owning form is submitted. There is no synchronous "store on submit" path.
 *
 * Store the `disk:path` reference these methods return, never the output of
 * {@see url()} — a resolved URL breaks when `APP_URL` or a CDN domain changes,
 * and a private file has no stable URL at all, its URL being signed per request.
 *
 * Promotion is DESTRUCTIVE, so pass every destination disk to a single
 * {@see promote()} call; a second call with the same token finds nothing left.
 *
 * The implementation lives in {@see FileStore}, {@see HtmlContent} and
 * {@see ImageProcessor} — prefer those in new code.
 */
final class FileHelper
{
    /**
     * @param  string|array<int, string>|null  $disks  Defaults to `uploads.default_disk`.
     * @return ($disks is array ? array<string, string> : string|null)
     *
     * @see FileStore::promote()
     */
    public static function promote(?string $value, string $type, ?int $userId = null, string|array|null $disks = null): string|array|null
    {
        return FileStore::promote($value, $type, $userId, $disks);
    }

    /** @see FileStore::promoteToPublic() */
    public static function promoteToPublic(?string $value, string $type, ?int $userId = null): ?string
    {
        return FileStore::promoteToPublic($value, $type, $userId);
    }

    /** @see FileStore::promoteToPrivate() */
    public static function promoteToPrivate(?string $value, string $type, ?int $userId = null): ?string
    {
        return FileStore::promoteToPrivate($value, $type, $userId);
    }

    /**
     * @param  array<int, string>  $values
     * @param  string|array<int, string>|null  $disks
     * @return array<string, mixed>
     *
     * @see FileStore::promoteMany()
     */
    public static function promoteMany(array $values, string $type, ?int $userId = null, string|array|null $disks = null): array
    {
        return FileStore::promoteMany($values, $type, $userId, $disks);
    }

    /** @see FileStore::thumbnail() */
    public static function thumbnail(?string $reference, int $width = 300, ?int $height = null, string|array|null $disks = null): string|array|null
    {
        return FileStore::thumbnail($reference, $width, $height, $disks);
    }

    /** @see FileStore::url() */
    public static function url(?string $reference): ?string
    {
        return FileStore::url($reference);
    }

    /** @see FileStore::path() */
    public static function path(?string $reference): ?string
    {
        return FileStore::path($reference);
    }

    /** @see FileStore::find() */
    public static function find(?string $reference): ?StoredFile
    {
        return FileStore::find($reference);
    }

    /** @see FileStore::delete() */
    public static function delete(?string $reference): void
    {
        FileStore::delete($reference);
    }

    /** @see FileStore::deleteIfOwnedBy() */
    public static function deleteIfOwnedBy(?string $reference, ?int $userId): void
    {
        FileStore::deleteIfOwnedBy($reference, $userId);
    }

    /** @see HtmlContent::sanitizeHtml() */
    public static function sanitizeHtml(?string $html): string
    {
        return HtmlContent::sanitizeHtml($html);
    }

    /** @see HtmlContent::promoteImagesInHtml() */
    public static function promoteImagesInHtml(?string $html, string $type, ?int $userId = null, string|array|null $disks = null): string
    {
        return HtmlContent::promoteImagesInHtml($html, $type, $userId, $disks);
    }

    /** @see HtmlContent::deleteRemovedPromotedImages() */
    public static function deleteRemovedPromotedImages(?string $previousHtml, ?string $currentHtml, string $type, ?int $userId = null): void
    {
        HtmlContent::deleteRemovedPromotedImages($previousHtml, $currentHtml, $type, $userId);
    }

    /** @see ImageProcessor::processImage() */
    public static function processImage(StoredFile $file, ?int $maxWidth = null, ?int $maxHeight = null, bool $optimize = true): void
    {
        ImageProcessor::processImage($file, $maxWidth, $maxHeight, $optimize);
    }
}

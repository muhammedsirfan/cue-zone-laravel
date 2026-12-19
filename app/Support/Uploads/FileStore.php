<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use App\Models\StoredUpload;
use App\Models\TemporaryFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Promotion and lifecycle for uploaded files: moving a staged `file_token` to
 * its permanent home, deriving thumbnails, resolving a stored reference back to
 * a URL or path, and deleting.
 *
 * Store the `disk:path` reference these methods RETURN — never the output of
 * {@see self::url()}. A resolved URL breaks as soon as `APP_URL` or a CDN domain
 * changes, and a file on a private disk has no stable URL at all, because its
 * URL is signed per request.
 *
 * Promotion is DESTRUCTIVE — it moves the file out of the staging directory and
 * deletes the `temporary_files` row — so pass every disk to a single
 * {@see self::promote()} call. A second call with the same token finds nothing.
 */
final class FileStore
{
    /**
     * Promote a staged `file_token` to its permanent home on one or more disks.
     *
     * Returns the `disk:path` reference to persist — a single string when one
     * disk was named (or defaulted), or a `disk => reference` map when several
     * were. An already-stored reference (an unchanged value on edit) is returned
     * as-is; an empty, unknown, foreign or malformed value yields null (or an
     * empty map).
     *
     * Pass `$userId` (typically `auth()->id()`) to require ownership: a token
     * can only be promoted by the user who uploaded it, so a leaked or guessed
     * token cannot be claimed by another account.
     *
     * @param  string|array<int, string>|null  $disks  Defaults to `uploads.default_disk`.
     * @return ($disks is array ? array<string, string> : string|null)
     */
    public static function promote(?string $value, string $type, ?int $userId = null, string|array|null $disks = null): string|array|null
    {
        $wantsMap = is_array($disks);
        $token = $value !== null ? mb_trim($value) : '';

        if ($token === '') {
            return $wantsMap ? [] : null;
        }

        // An unchanged value on edit is already a reference; hand it straight
        // back. Anything that is neither a reference of ours nor a bare token
        // is rejected here — that is what stops a caller-supplied external URL
        // or traversal path being persisted as though we had stored it.
        $existing = StoredFile::parse($token);

        if ($existing instanceof StoredFile) {
            return $wantsMap ? [$existing->disk => $existing->reference()] : $existing->reference();
        }

        if (! Str::isUuid($token)) {
            return $wantsMap ? [] : null;
        }

        // Locked until the row is deleted, so two requests promoting one token cannot both read it and both store it.
        $references = DB::transaction(function () use ($token, $userId, $type, $disks): ?array {
            $temporary = TemporaryFile::query()
                ->where('folder', $token)
                ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
                ->lockForUpdate()
                ->first();

            if (! $temporary instanceof TemporaryFile) {
                return null;
            }

            return self::moveToPermanent($temporary, $type, $disks);
        });

        if ($references === null) {
            return $wantsMap ? [] : null;
        }

        return $wantsMap ? $references : (($references === []) ? null : reset($references));
    }

    /**
     * Promote to the default public disk. Sugar over {@see promote()}; use that
     * directly for any other destination.
     *
     * The web server serves a public disk directly, so `PdfHeaders`' sandbox does not
     * apply: use it for images only, and promote documents to a private disk.
     */
    public static function promoteToPublic(?string $value, string $type, ?int $userId = null): ?string
    {
        return self::promote($value, $type, $userId, (string) config('uploads.public_disk', 'public'));
    }

    /** Promote to the private disk, reachable only through a signed route. */
    public static function promoteToPrivate(?string $value, string $type, ?int $userId = null): ?string
    {
        return self::promote($value, $type, $userId, (string) config('uploads.private_disk', 'local'));
    }

    /**
     * Promote a list of `file_token`s (mixed with any already-stored
     * references), dropping any that fail.
     *
     * @param  array<int, mixed>  $values
     * @param  string|array<int, string>|null  $disks
     * @return array<int, string>
     */
    public static function promoteMany(array $values, string $type, ?int $userId = null, string|array|null $disks = null): array
    {
        $resolved = [];

        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }

            $promoted = self::promote($value, $type, $userId, $disks);

            if (is_string($promoted)) {
                $resolved[] = $promoted;
            }
        }

        return $resolved;
    }

    /**
     * Generate a downscaled copy of an already-promoted image, stored beside the
     * original as `{name}_{width}x{height}.{ext}`.
     *
     * A thumbnail is a DERIVATIVE — a new, smaller file — which is why it is a
     * method of its own rather than another entry in {@see promote()}'s `$disks`
     * list. It returns references in the same shape, so the caller persists them
     * in whichever column it likes.
     *
     * @param  string|array<int, string>|null  $disks
     * @return ($disks is array ? array<string, string> : string|null)
     */
    public static function thumbnail(?string $reference, int $width = 300, ?int $height = null, string|array|null $disks = null): string|array|null
    {
        $wantsMap = is_array($disks);
        $source = StoredFile::parse($reference);

        if (! $source instanceof StoredFile || ! $source->exists() || ! ImageProcessor::isImage($source)) {
            return $wantsMap ? [] : null;
        }

        $height ??= $width;
        $extension = pathinfo($source->path, PATHINFO_EXTENSION);
        $name = pathinfo($source->path, PATHINFO_FILENAME);
        $filename = "{$name}_{$width}x{$height}".($extension !== '' ? ".{$extension}" : '');

        $references = [];

        foreach (self::resolveDisks($disks ?? $source->disk) as $diskName) {
            $target = new StoredFile($diskName, $source->sibling($filename)->path);

            self::copyBetweenDisks($source, $target);
            ImageProcessor::processImage($target, $width, $height, optimize: true);

            $references[$diskName] = $target->reference();
        }

        return $wantsMap ? $references : (($references === []) ? null : reset($references));
    }

    /**
     * A URL a browser can fetch for a stored reference — direct for a public
     * disk, a short-lived signed route otherwise.
     *
     * For rendering only. Never persist this; persist the reference.
     */
    public static function url(?string $reference): ?string
    {
        return StoredFile::parse($reference)?->url();
    }

    /** The disk-relative path for a stored reference, or null when it is not ours. */
    public static function path(?string $reference): ?string
    {
        return StoredFile::parse($reference)?->path;
    }

    /** Resolve a stored reference to the file itself, or null when unreadable. */
    public static function find(?string $reference): ?StoredFile
    {
        $file = StoredFile::parse($reference);

        return $file instanceof StoredFile && $file->exists() ? $file : null;
    }

    /**
     * Delete a stored file only when this user is the one who stored it.
     *
     * `promote()` returns an already-stored reference untouched, so any form
     * field accepting a raw reference lets one user point their own record at
     * someone else's file. The replace-on-edit path would then delete it. Failing
     * to delete leaves an orphan, which a retention job can still reach; deleting
     * someone else's file is irreversible.
     *
     * The same reasoning already guards editor images in
     * {@see HtmlContent::deleteRemovedPromotedImages()}.
     */
    public static function deleteIfOwnedBy(?string $reference, ?int $userId): void
    {
        $file = StoredFile::parse($reference);

        if (! $file instanceof StoredFile) {
            return;
        }

        $owned = StoredUpload::query()
            ->where('reference', $file->reference())
            ->where('user_id', $userId)
            ->exists();

        if ($owned) {
            self::delete($reference);
        }
    }

    /** Delete a stored file and forget the row tracking it. */
    public static function delete(?string $reference): void
    {
        $file = StoredFile::parse($reference);

        if (! $file instanceof StoredFile) {
            return;
        }

        $file->delete();

        StoredUpload::query()->where('reference', $file->reference())->delete();
    }

    /**
     * Copy a staged file to its permanent home on every requested disk and record
     * it for `$userId`. The caller owns the staging file and its row.
     *
     * No processing here: the image was already downscaled and optimized once at
     * staging, so promoting to three disks copies three times rather than
     * re-encoding three times.
     *
     * @param  string|array<int, string>|null  $disks
     * @return array<string, string>
     */
    public static function copyStaged(StoredFile $staging, string $type, string $folder, string $filename, string|array|null $disks, ?int $userId = null): array
    {
        $uploadType = UploadType::make($type);
        $destination = "uploads/{$uploadType->folder()}/{$folder}/{$filename}";
        $references = [];

        foreach (self::resolveDisks($disks) as $diskName) {
            $target = new StoredFile($diskName, $destination);

            self::copyBetweenDisks($staging, $target);

            StoredUpload::query()->updateOrCreate(
                ['reference' => $target->reference()],
                ['user_id' => $userId, 'type' => $uploadType->name],
            );

            $references[$diskName] = $target->reference();
        }

        return $references;
    }

    /**
     * Move a staged file to its permanent home on every requested disk.
     *
     * @param  string|array<int, string>|null  $disks
     * @return array<string, string>
     */
    private static function moveToPermanent(TemporaryFile $temporary, string $type, string|array|null $disks): array
    {
        $staging = new StoredFile((string) config('uploads.temp_disk', 'local'), $temporary->temporaryPath());

        // Nothing staged means nothing to promote. Drop the dangling row and
        // report failure, rather than handing back a reference to a file that
        // was never written.
        if (! $staging->exists()) {
            $temporary->delete();

            return [];
        }

        $references = self::copyStaged($staging, $type, $temporary->folder, $temporary->filename, $disks, $temporary->user_id);

        $staging->filesystem()->deleteDirectory($temporary->temporaryDirectory());
        $temporary->delete();

        return $references;
    }

    /** Stream a file from one disk to another without buffering it in memory. */
    private static function copyBetweenDisks(StoredFile $source, StoredFile $target): void
    {
        $stream = $source->filesystem()->readStream($source->path);

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read {$source->reference()} for copy.");
        }

        try {
            $written = $target->filesystem()->writeStream($target->path, $stream, [
                'visibility' => StoredFile::isPublicDisk($target->disk) ? 'public' : 'private',
            ]);

            if ($written === false) {
                throw new RuntimeException("Unable to write {$target->reference()} during copy.");
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  string|array<int, string>|null  $disks
     * @return array<int, string>
     */
    private static function resolveDisks(string|array|null $disks): array
    {
        if ($disks === null) {
            return [(string) config('uploads.default_disk', 'local')];
        }

        if (is_string($disks)) {
            return [$disks];
        }

        return array_values(array_unique(array_map(strval(...), $disks)));
    }
}

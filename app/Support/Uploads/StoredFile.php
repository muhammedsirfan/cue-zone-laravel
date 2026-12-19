<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Stringable;

/**
 * A reference to a file this application stored, in the canonical `disk:path`
 * form — for example `public:uploads/products/9f8c.../bottle.jpg`.
 *
 * The `disk:` prefix is what makes a stored value self-describing: reading a file
 * back needs to know which disk holds it, and a bare path cannot say.
 *
 * THIS is what belongs in a database column, never a resolved URL — see
 * {@see \App\Helpers\FileHelper} for why.
 */
final readonly class StoredFile implements Stringable
{
    /** `uploads/{type}/{uuid}/{filename}` — the only shape we ever write. */
    private const string PATH_PATTERN = '#^uploads/[a-z0-9-]+/[0-9a-f-]{36}/[^/]+$#i';

    /** A `disk:path` reference. Excludes `http:`/`https:` via the `//` guard. */
    private const string REFERENCE_PATTERN = '#^([a-z0-9][a-z0-9_-]*):(?!//)(.+)$#i';

    public function __construct(
        public string $disk,
        public string $path,
    ) {}

    public function __toString(): string
    {
        return $this->reference();
    }

    /**
     * Parse a stored value into a reference, or null when it is not one of ours.
     *
     * Returning null for anything unrecognised is a security control, not a
     * convenience: it is what stops a caller-supplied string (an external URL,
     * a traversal path) being treated as though this application had stored it.
     *
     * A URL this application emitted also resolves, because editor HTML stores
     * images as `<img src>` — a browser needs a URL there, not a reference — and
     * {@see \App\Helpers\FileHelper::deleteRemovedPromotedImages()} has to map
     * those back. Only URLs under a disk of ours match; anything else is null.
     */
    public static function parse(?string $value): ?self
    {
        $reference = $value !== null ? mb_trim($value) : '';

        if ($reference === '') {
            return null;
        }

        if (preg_match(self::REFERENCE_PATTERN, $reference, $matches) === 1) {
            $disk = mb_strtolower($matches[1]);

            if (self::isConfiguredDisk($disk)) {
                return self::make($disk, $matches[2]);
            }
        }

        return self::fromUrl($reference);
    }

    /**
     * A disk whose files are served directly by the web server or a CDN. Set
     * `'visibility' => 'public'` on a disk in `config/filesystems.php` to opt it
     * in; anything else is treated as private and served through a signed route.
     */
    public static function isPublicDisk(string $disk): bool
    {
        return config("filesystems.disks.{$disk}.visibility") === 'public';
    }

    /** The canonical `disk:path` string to persist. */
    public function reference(): string
    {
        return "{$this->disk}:{$this->path}";
    }

    /**
     * A URL a browser can fetch. Public disks resolve to a direct URL; every
     * other disk gets a short-lived signed route, so a private file is never
     * reachable without a fresh, expiring grant.
     *
     * For rendering only — see the class docblock on why this is never stored.
     */
    public function url(): string
    {
        if (self::isPublicDisk($this->disk)) {
            return $this->filesystem()->url($this->path);
        }

        return URL::temporarySignedRoute(
            'files.show',
            now()->addMinutes((int) config('uploads.signed_url_ttl', 30)),
            ['disk' => $this->disk, 'path' => $this->path],
        );
    }

    public function filesystem(): Filesystem
    {
        return Storage::disk($this->disk);
    }

    public function exists(): bool
    {
        return $this->filesystem()->exists($this->path);
    }

    public function delete(): void
    {
        if ($this->exists()) {
            $this->filesystem()->delete($this->path);
        }
    }

    /** The directory holding this file — each upload gets its own token folder. */
    public function directory(): string
    {
        return Str::beforeLast($this->path, '/');
    }

    /** A sibling path in the same folder, used for variants such as thumbnails. */
    public function sibling(string $filename): self
    {
        return new self($this->disk, $this->directory().'/'.$filename);
    }

    private static function isConfiguredDisk(string $disk): bool
    {
        return is_array(config("filesystems.disks.{$disk}"));
    }

    /**
     * Build a reference, rejecting any path that is not one we could have
     * written. This is the traversal guard: `..` never reaches Flysystem.
     */
    private static function make(string $disk, string $path): ?self
    {
        $normalized = mb_ltrim(mb_trim($path), '/');

        if (! preg_match(self::PATH_PATTERN, $normalized)) {
            return null;
        }

        return new self($disk, $normalized);
    }

    /**
     * Resolve a URL we emitted back to its reference, by matching it against
     * each public disk's own URL prefix.
     *
     * Both the absolute form (`https://app.test/storage/uploads/...`) and the
     * root-relative one (`/storage/uploads/...`) are accepted, since which one
     * `url()` produces depends on the disk's configuration. A URL belonging to
     * no disk of ours resolves to null rather than to a path, so an
     * attacker-supplied external URL can never become a local file read.
     */
    private static function fromUrl(string $value): ?self
    {
        /** @var array<string, array<string, mixed>> $disks */
        $disks = config('filesystems.disks', []);

        foreach (array_keys($disks) as $disk) {
            if (! self::isPublicDisk((string) $disk)) {
                continue;
            }

            $prefix = mb_rtrim((string) Storage::disk((string) $disk)->url(''), '/').'/';

            if ($prefix === '/') {
                continue;
            }

            foreach ([$prefix, parse_url($prefix, PHP_URL_PATH)] as $candidate) {
                if (is_string($candidate) && $candidate !== '/' && str_starts_with($value, $candidate)) {
                    return self::make((string) $disk, Str::after($value, $candidate));
                }
            }
        }

        return null;
    }
}

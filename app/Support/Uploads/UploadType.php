<?php

declare(strict_types=1);

namespace App\Support\Uploads;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * One upload context from `config/uploads.php` — its validation rules, the
 * extensions it may be stored under, and how its images are post-processed.
 *
 * A type describes what is intrinsic to the FILE. It deliberately says nothing
 * about which disk the file ends up on: that is a call-site argument to
 * {@see \App\Helpers\FileHelper::promote()}, so two forms can upload the same
 * type to different destinations.
 */
final readonly class UploadType
{
    /** Longest stored basename; see safeFilename(). */
    private const int MAX_BASENAME = 100;

    /**
     * @param  array{rules?: array<int, string>, extensions?: array<int, string>, dimensions?: array<string, int>, max_width?: int, max_height?: int, optimize?: bool, permission?: string, api?: bool, variants?: array<string, array{width?: int, height?: int}>}  $config
     */
    private function __construct(
        public string $name,
        private array $config,
    ) {}

    public static function make(string $name): self
    {
        $config = config("uploads.types.{$name}");

        if (! is_array($config)) {
            throw new InvalidArgumentException("Unknown upload type [{$name}].");
        }

        return new self($name, $config);
    }

    public static function exists(string $name): bool
    {
        return is_array(config("uploads.types.{$name}"));
    }

    /** @return array<int, string> */
    public static function names(): array
    {
        return array_keys((array) config('uploads.types', []));
    }

    /**
     * The full rule set: the type's own rules, plus an `extensions:` rule and a
     * `dimensions:` rule built from config so the three can never drift apart.
     *
     * `extensions` matters because `mimes`/`mimetypes` validate the file's
     * CONTENTS and say nothing about the name the client chose — Laravel's docs
     * are explicit that a real PNG named `photo.txt` passes `mimes:png`.
     * `dimensions` matters because `max:` caps bytes, and a small file can
     * decode to an enormous bitmap.
     *
     * @return array<int, string>
     */
    public function rules(): array
    {
        $rules = $this->config['rules'] ?? [];

        if ($this->extensions() !== []) {
            $rules[] = 'extensions:'.implode(',', $this->extensions());
        }

        $dimensions = $this->config['dimensions'] ?? [];

        if ($dimensions !== []) {
            $constraints = [];

            foreach ($dimensions as $key => $value) {
                $constraints[] = "{$key}={$value}";
            }

            $rules[] = 'dimensions:'.implode(',', $constraints);
        }

        return $rules;
    }

    /** @return array<int, string> */
    public function extensions(): array
    {
        return array_map(mb_strtolower(...), $this->config['extensions'] ?? []);
    }

    /** The permission a user needs to stage this type, or null when any signed-in user may. */
    public function permission(): ?string
    {
        return $this->config['permission'] ?? null;
    }

    /** Whether a token holder (a customer) may stage this type through the API. Off unless the type opts in. */
    public function stagedThroughApi(): bool
    {
        return $this->config['api'] ?? false;
    }

    public function maxWidth(): ?int
    {
        return $this->config['max_width'] ?? null;
    }

    public function maxHeight(): ?int
    {
        return $this->config['max_height'] ?? null;
    }

    public function optimizes(): bool
    {
        return $this->config['optimize'] ?? true;
    }

    /**
     * Named derivatives generated at promote time, e.g. `thumb`.
     *
     * @return array<string, array{width?: int, height?: int}>
     */
    public function variants(): array
    {
        return $this->config['variants'] ?? [];
    }

    /** The permanent folder segment, slugged so a type can never traverse. */
    public function folder(): string
    {
        $slug = Str::slug(mb_trim($this->name, " \/"), '-');

        return $slug !== '' ? $slug : 'file';
    }

    /**
     * A filesystem-safe filename for an uploaded file.
     *
     * The extension is only ever one this type explicitly allows — never
     * whatever the client happened to send. Trusting the client extension is
     * how a PNG that passes `mimes:png` ends up stored as `evil.html` and
     * served as HTML from our own origin.
     *
     * The client's own extension wins when it IS allowed, purely so a familiar
     * `.jpg` survives rather than being rewritten to the canonical `.jpeg`;
     * otherwise the content-guessed extension is used, and failing that the
     * type's first allowed extension.
     */
    public function safeFilename(UploadedFile $file): string
    {
        // Capped, because the basename is the only unbounded part of a stored
        // reference (`{disk}:uploads/{type}/{uuid}/{name}`) and that reference
        // lives in a varchar(191). Under strict mode the overflow is a hard
        // error — thrown AFTER the bytes have been copied to the permanent disk,
        // stranding a file with no `stored_uploads` row for any retention job to
        // find. 100 characters leaves room for the longest type folder and the
        // uuid segment.
        $base = mb_substr(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file', 0, self::MAX_BASENAME);
        $allowed = $this->extensions();

        $candidates = [
            mb_strtolower($file->getClientOriginalExtension()),
            mb_strtolower((string) $file->extension()),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && in_array($candidate, $allowed, true)) {
                return "{$base}.{$candidate}";
            }
        }

        return $allowed !== [] ? "{$base}.{$allowed[0]}" : $base;
    }
}

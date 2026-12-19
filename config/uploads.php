<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Temporary (staging) Disk
    |--------------------------------------------------------------------------
    |
    | Where a file lands the moment it is uploaded, before the owning form is
    | submitted. This MUST be a private disk: a staged upload is previewed
    | through a short-lived signed, owner-scoped route
    | (`App\Http\Controllers\FileController::staged`), never by a public URL.
    | Staging publicly would leave every upload world-readable for the whole
    | prune window.
    |
    */

    'temp_disk' => env('UPLOAD_TEMP_DISK', env('UPLOAD_PRIVATE_DISK', 'local')),

    /*
    |--------------------------------------------------------------------------
    | Default Permanent Disk
    |--------------------------------------------------------------------------
    |
    | Used when a caller does not name one. The destination is a CALL-SITE
    | decision, not a property of the upload type — see FileHelper::promote(),
    | which accepts one disk or many and returns a reference per disk. Adding a
    | new destination (a second bucket, R2, a per-tenant disk) means adding a
    | disk to `config/filesystems.php`; no code here changes.
    |
    */

    'default_disk' => env('UPLOAD_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Public Permanent Disk
    |--------------------------------------------------------------------------
    |
    | Where promoteToPublic() sends a file. Separate from `default_disk` on
    | purpose: the default is private, so resolving "public" from it would have
    | made promoteToPublic() quietly promote to a private disk.
    |
    */

    'public_disk' => env('UPLOAD_PUBLIC_DISK', 'public'),

    /*
    |--------------------------------------------------------------------------
    | Decompression Bomb Ceiling (megapixels)
    |--------------------------------------------------------------------------
    |
    | An image above this is never decoded: no re-encode, no downscale, no
    | optimizer pass. Only an allowlist of its segments and chunks survives,
    | byte by byte, and a warning is logged. Its EXIF, XMP, IPTC and GPS go; a
    | sideways photo keeps a minimal EXIF holding the orientation alone, so
    | viewers still turn it upright. `max:` in a type's rules caps the file's
    | BYTES, which a bomb defeats trivially: a 2 MB PNG of solid colour can
    | decode to gigabytes. Decoding also needs memory, so the effective ceiling
    | drops further when PHP's `memory_limit` cannot hold the image; run
    | production with 512M or more.
    |
    */

    'max_megapixels' => (int) env('UPLOAD_MAX_MEGAPIXELS', 50),

    /*
    |--------------------------------------------------------------------------
    | Private Permanent Disk
    |--------------------------------------------------------------------------
    |
    | For files that must not be world-readable once promoted — email
    | attachments, signed documents. Served only through the signed, expiring
    | route in `App\Http\Controllers\FileController`, or read back in-process
    | (an email attaches the bytes, it does not link to them).
    |
    */

    'private_disk' => env('UPLOAD_PRIVATE_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Signed URL Lifetime (minutes)
    |--------------------------------------------------------------------------
    |
    | How long a signed URL for a staged or private file stays valid. Short by
    | design: the frontend re-requests one whenever it needs to render again.
    |
    */

    'signed_url_ttl' => (int) env('UPLOAD_SIGNED_URL_TTL', 30),

    /*
    |--------------------------------------------------------------------------
    | How long a temporary file may live before it is pruned (hours).
    |--------------------------------------------------------------------------
    */

    'prune_after_hours' => (int) env('UPLOAD_PRUNE_AFTER_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Outstanding Staged Uploads Per User
    |--------------------------------------------------------------------------
    |
    | A cap on unclaimed `temporary_files` rows, so a single account cannot fill
    | the disk by uploading in a loop. Reached only by files never attached to a
    | record; the pruner clears them after `prune_after_hours`.
    |
    */

    'max_pending_per_user' => (int) env('UPLOAD_MAX_PENDING_PER_USER', 50),

    /*
    |--------------------------------------------------------------------------
    | API Upload Lifetime
    |--------------------------------------------------------------------------
    |
    | Hours a file staged through the API (`api_uploads`) stays claimable by its
    | `upload_token` before `uploads:prune-api` removes it.
    |
    */

    'api_ttl_hours' => (int) env('API_UPLOAD_TTL_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Upload Types
    |--------------------------------------------------------------------------
    |
    | The `type` sent to `POST /api/upload` selects a rule set here and names the
    | permanent folder (`uploads/{type}/...`). A type describes what is intrinsic
    | to the FILE — how it is validated, what it may be named, how it is
    | post-processed. It deliberately says nothing about WHERE the file is
    | stored; that is the caller's choice (see `default_disk` above).
    |
    | Keys:
    |   - `rules`      — base validation. `mimes`/`mimetypes` read the file's
    |                    actual contents (magic numbers), not its name.
    |   - `extensions` — the allowed user-assigned extensions, AND the allowlist
    |                    the stored filename's extension is constrained to.
    |                    `mimes` validates content only, so without this a real
    |                    PNG named `evil.html` would be stored as `.html` and
    |                    served as HTML from our own origin. UploadType appends
    |                    the `extensions:` rule from this list automatically.
    |   - `dimensions` — a hard pixel ceiling, checked from the image header
    |                    before anything decodes it. `max` caps BYTES, and a
    |                    small file can decode to an enormous bitmap, so this is
    |                    what actually stops a decompression bomb. UploadType
    |                    appends the `dimensions:` rule automatically.
    |   - `max_width` / `max_height` — post-storage downscale target (fit within
    |                    the box, aspect ratio preserved, never upscaled). These
    |                    are NOT validation; `dimensions` is.
    |   - `optimize`   — lossless-ish compression (default true).
    |   - `permission` — optional. A permission name the user must hold to stage
    |                    this type at all (403 otherwise, before the file is
    |                    read). Without it any signed-in user may stage the type,
    |                    so a large or sensitive type should set one.
    |   - `api`        — optional, default false. `true` lets a token holder (a
    |                    customer) stage this type through `POST /customer/uploads`
    |                    (403 otherwise). Opt in only small, image-like types: an
    |                    API client holds up to 20 staged files at once.
    |
    | Thumbnails are NOT declared here: a derivative is created explicitly by
    | the caller via FileHelper::thumbnail(), which returns its own reference.
    |
    | Add a key here to support a new upload context — no controller change.
    | `max` is in kilobytes.
    |
    | These are the foundation's types. A project adds its own in
    | `config/project/uploads.php`, which is merged over this list at boot.
    |
    */

    'types' => [

        'image' => [
            'api' => true,
            'rules' => ['file', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:5120'],
            'extensions' => ['jpeg', 'jpg', 'png', 'gif', 'webp'],
            'dimensions' => ['max_width' => 6000, 'max_height' => 6000],
            'max_width' => 2000,
            'max_height' => 2000,
            'optimize' => true,
        ],

        'avatar' => [
            'api' => true,
            'rules' => ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            'extensions' => ['jpeg', 'jpg', 'png', 'webp'],
            'dimensions' => ['max_width' => 4000, 'max_height' => 4000],
            'max_width' => 512,
            'max_height' => 512,
            'optimize' => true,
        ],

        // Inline images inserted into the rich-text editor (XFormEditor).
        'editor' => [
            'rules' => ['file', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:5120'],
            'extensions' => ['jpeg', 'jpg', 'png', 'gif', 'webp'],
            'dimensions' => ['max_width' => 6000, 'max_height' => 6000],
            'max_width' => 1600,
            'max_height' => 1600,
            'optimize' => true,
        ],

        'document' => [
            'rules' => ['file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
            'extensions' => ['pdf'],
        ],

        // Email attachments. Broader than `document` (pdf only) because an
        // operator attaching a price list or a spreadsheet is the common case.
        // Every entry carries a `mimetypes:` counterpart so the file's contents
        // must agree with its extension — `mimes` alone would accept anything
        // sniffing as text/plain under a `.csv` or `.txt` name.
        'attachment' => [
            'rules' => [
                'file',
                'mimes:pdf,doc,docx,xls,xlsx,csv,txt,png,jpg,jpeg',
                'mimetypes:application/pdf,application/msword,'
                    .'application/vnd.openxmlformats-officedocument.wordprocessingml.document,'
                    .'application/vnd.ms-excel,'
                    .'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'
                    .'text/csv,text/plain,image/png,image/jpeg',
                'max:10240',
                // No `dimensions` rule here, unlike the image-only types: this type
                // also accepts PDFs and spreadsheets, and the rule fails every
                // non-image file. The decompression-bomb ceiling is enforced
                // instead by App\Support\Uploads\ImageProcessor, which refuses to
                // decode an image above a pixel budget whatever its type.
            ],
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'png', 'jpg', 'jpeg'],
        ],

        'video' => [
            'rules' => ['file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:51200'],
            'extensions' => ['mp4', 'mov', 'webm'],
        ],

    ],

];

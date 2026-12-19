---
paths:
  - "app/Helpers/FileHelper.php"
  - "app/Support/Uploads/**"
  - "app/Http/Controllers/Api/UploadController.php"
  - "app/Http/Controllers/FileController.php"
  - "app/Console/Commands/PruneTemporaryFiles.php"
  - "config/uploads.php"
  - "app/Rules/OwnedUpload.php"
  - "app/Rules/OwnedApiUpload.php"
  - "app/Http/Controllers/Api/V1/Customer/UploadController.php"
  - "app/Console/Commands/PruneApiUploads.php"
---

# Uploads

## `FileHelper` is a facade; the implementation lives in `app/Support/Uploads/`

`FileHelper` is a thin delegating facade over three focused classes in `app/Support/Uploads/`:

- `FileStore` — promotion and lifecycle (`promote`, `promoteMany`, `thumbnail`, `url`, `path`, `find`, `delete`)
- `HtmlContent` — rich-text (`sanitizeHtml`, `promoteImagesInHtml`, `deleteRemovedPromotedImages`)
- `ImageProcessor` — resizing and optimising (`processImage`, `isImage`)

Dependency direction is one-way: `HtmlContent` → `FileStore` → `ImageProcessor`. Keep it that way. Prefer the concrete class in new code; `FileHelper` stays so existing call sites (and the rules below, which still name `FileHelper::`) keep working.

## Store the disk:path upload reference, never a resolved URL

Upload columns hold the `disk:path` reference `FileHelper::promote()`/`thumbnail()` return (e.g. `public:uploads/image/{uuid}/bottle.jpg`), never the output of `FileHelper::url()`. Persisting a URL passes every test on a public disk and only breaks later — when APP_URL or a CDN domain moves, or when the column is pointed at a private disk, whose URL must be signed per request. Resolve at render time with an accessor (see the demo resource's imageUrl accessor) and send `*_url` to the frontend alongside the raw reference the form submits back.

The destination is a CALL-SITE argument, not a property of the upload type: `promote($token, $type, $userId, disks: ['public','s3'])` returns one reference per disk and the caller decides how many columns to give them. Adding a destination = adding a disk to config/filesystems.php, nothing else. A disk counts as public only if its config sets `'visibility' => 'public'`; everything else is served through the signed `files.show` route.

Promotion is DESTRUCTIVE — it moves the staged file and deletes the `temporary_files` row — so pass every disk to ONE promote() call. A second call finds nothing.

Thumbnails are derivatives via `FileHelper::thumbnail()`, not another entry in `disks`.

Staged uploads are always private + previewed through a short-lived signed, owner-scoped route. There is no config toggle making them public.

Security invariants, all regression-tested — do not relax:

- `config/uploads.php` types MUST keep `extensions` and `dimensions`. `mimes`/`mimetypes` validate CONTENTS only, so without `extensions` a real PNG named `evil.html` passes and is served as HTML from our own origin; `max:` caps bytes, so only `dimensions` stops a decompression bomb.
- Stored filenames take their extension from the type's allowlist, never from the client.
- `StoredFile::parse()` returns null for anything that is not ours (external URL, traversal, unknown disk). That is the control stopping a user-supplied string being persisted or read back — keep it failing closed.
- Every JPEG, PNG and WebP loses its metadata before it is stored: `UploadController` strips the request's own temp file with `ImageProcessor::processLocalFile()`, so no unstripped copy is ever staged. Above `uploads.max_megapixels` (or the free memory) the image is stripped byte by byte, never decoded. Do not restore the store-then-process order.
- A type may set `permission`; `UploadController::store` refuses (403) a user without it before reading the file.
- A PDF served inline carries `Content-Security-Policy: sandbox` and `nosniff` (`PdfHeaders`); `FileController` routes every response it sends through it. A file promoted with `promoteToPublic()` is served by the web server directly, with no sandbox, so documents (PDF and other non-images) belong on a private disk and only images go to a public one. Whether a stored file is an image is decided by its content, never its extension.
- Editor HTML is sanitized on WRITE by `FileHelper::sanitizeHtml()` (HTMLPurifier allowlist); the render sites rely on it.
- `deleteRemovedPromotedImages()` is scoped by `stored_uploads.user_id` so removing a pasted image cannot delete another user's file.

## API identities stage in `api_uploads`

A token holder (a customer now, a project's own identity later) stages through `ApiUploads::stage()` into `api_uploads`, keyed on a morph `owner`, not into `temporary_files`, whose `user_id` is a staff user. The invariants are the same: the type's rules, extension and content are checked first, metadata is stripped from the request's own temp file before it is stored, and a type with a `permission` is refused (a customer holds none). A type is stageable through the API only when its config sets `'api' => true` (`UploadType::stagedThroughApi()`, 403 otherwise); today that is `image` and `avatar`, so a large type such as `video` never fills the disk from a token. The pending cap counts every row, expired or not, under a per-owner `Cache::lock`, and a token that is not a UUID is a 422 from `OwnedApiUpload` and a 404 from `promote()`. `ApiUploads::promote($token, $type, $owner, $disks)` locks the row `FOR UPDATE`, copies through `FileStore::copyStaged()` and deletes the row, so a token is single use and another owner's, another type's or an expired token is a 404. Validate a submitted token with `OwnedApiUpload`. Like `promote()`, pass every disk to one call.

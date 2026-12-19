# Uploads and the rich-text editor

Contents: The flow; Frontend; Backend; Rich-text editor; Adding an upload type; Known gotchas.

Files upload **before** the form is submitted. The form carries a token, and the controller turns that token into a permanent file. The editor rides the same pipeline for pasted images.

`.ai/rules/uploads.md` holds the security invariants and the `FileHelper` → `FileStore`/`HtmlContent`/`ImageProcessor` layering; `.ai/rules/editor.md` holds the ProseMirror single-copy trap. This file is how you build with them. Read all three before changing the pipeline.

## The flow

```
XFormFileInput  ──POST internal/upload──▶  temporary_files row
     │                                     staged on the PRIVATE temp disk
     │  ◀── { file_token, filename, url, size }
     │
     ▼  form submits the token (or an existing disk:path reference)
FormRequest ── new OwnedUpload ──▶ controller
                                        │
                                        ▼
                          FileHelper::promote…()  ──▶  stored_uploads row
                                                       permanent disk
```

Promotion is **destructive**: it moves the staged file and deletes the `temporary_files` row. Pass every destination disk to one `promote()` call — a second call finds nothing.

## Frontend

```tsx
<XFormFileInput
  name="image"
  label="Image"
  uploadType="image" // a key in config/uploads.php, NOT a disk
  previewUrls={{ [product.image]: product.image_url }}
/>
```

- `uploadType` picks the server-side rule set. It says nothing about where the file lands — that is the controller's call.
- The field value is a `file_token` (new upload) or a stored `disk:path` reference (an edit that left the file alone). Never a raw `File`.
- `previewUrls` is required on edit pages. The stored value is `disk:path`, which the browser cannot resolve, so the page passes the server's resolution through.
- Uploading directly (outside a form) is `uploadTemporaryFile()` from `@/lib/upload`. It is XHR rather than `fetch` because only XHR reports progress.

## Backend

**Validate with `OwnedUpload`.** It accepts both shapes and scopes the reference case to the submitting user. Without it, anyone can attach any file the app has ever stored by typing its reference.

```php
'image' => ['required', new OwnedUpload],
```

**Promote in the controller, then store the reference.**

```php
$userId = $request->user()->id;

$data['image'] = FileHelper::promoteToPublic($request->input('image'), 'products', $userId);
$data['thumbnail'] = FileHelper::thumbnail($data['image']);
```

**Store the `disk:path` reference the promote returns, never `FileHelper::url()`.** A persisted URL passes every test on a public disk and breaks the day `APP_URL` moves, a CDN appears, or the column points at a private disk. Resolve at render time with an accessor:

```php
#[Appends(['image_url', 'thumbnail_url'])]

/** @return Attribute<?string, never> */
protected function imageUrl(): Attribute
{
    return Attribute::get(fn (): ?string => FileHelper::url($this->image));
}
```

**On update, clean up what you replaced — owner-scoped.**

```php
$newImage = FileHelper::promoteToPublic($request->input('image'), 'products', $userId);

if ($newImage !== $product->image) {
    FileHelper::deleteIfOwnedBy($product->image, $userId);
    FileHelper::deleteIfOwnedBy($product->thumbnail, $userId);
    $data['thumbnail'] = FileHelper::thumbnail($newImage);
}
```

`deleteIfOwnedBy`, not `delete`: a reference can be submitted verbatim, so an unscoped delete lets one user destroy another's file by pointing a record at it.

## Rich-text editor

`XFormEditor` writes HTML containing images that were staged like any other upload. Two calls own their lifecycle, and **update needs both**:

```php
// Both store and update: staged images become permanent, src rewritten.
$data['long_description'] = FileHelper::promoteImagesInHtml(
    $request->input('long_description'), 'editor', $userId,
);

// Update only: reap images the user removed in this edit.
FileHelper::deleteRemovedPromotedImages(
    $product->long_description, $data['long_description'], 'editor', $userId,
);
```

Order matters — compute the new HTML first, then diff it against the old. Both are scoped by `stored_uploads.user_id`, so removing a pasted image cannot delete someone else's file.

HTML is sanitised on **write** by `FileHelper::sanitizeHtml()` (HTMLPurifier allowlist). Render sites rely on that, so never persist editor HTML that skipped it.

## Adding an upload type

Add a key to `config/uploads.php` — in a project, `config/project/uploads.php`, which is merged over it. No controller changes.

A type must carry `extensions` and `dimensions` alongside its `rules`. `mimes` and `mimetypes` validate file _contents_ only, and `max:` caps bytes: without `extensions` a real PNG named `evil.html` is stored and served as HTML from our own origin, and without `dimensions` nothing stops a decompression bomb. `UploadType` appends both rules automatically from those keys.

Set `'api' => true` only on a type a mobile client may stage through `POST /api/v1/customer/uploads`; without it that route answers 403. API staging keeps its rows in `api_uploads` (morph owner, single-use `upload_token`), and a form takes the token with `new OwnedApiUpload($owner, 'type')` and `ApiUploads::promote()`.

`max_width`/`max_height` are a post-storage downscale target, not validation. Thumbnails are not declared here — they are derivatives created by an explicit `FileHelper::thumbnail()` call.

## Known gotchas

- **A second `promote()` silently no-ops.** It already moved the file and deleted the staging row. Promote once, to every disk you need, in one call.
- **`previewUrls` missing on an edit page** renders a broken image with no error — the value is a `disk:path`, which no browser can resolve.
- **Forgetting `deleteRemovedPromotedImages`** leaks a file per removed editor image. Nothing fails; the disk just grows.
- **`delete` instead of `deleteIfOwnedBy`** is a cross-user delete primitive.
- **Staged files are always private.** There is no config toggle to change that, and previewing one goes through a short-lived signed, owner-scoped route.
- **`StoredFile::parse()` returns null** for an external URL, a traversal attempt or an unknown disk. It fails closed — keep it that way.
- **`max_pending_per_user`** caps unclaimed staged files. A user who uploads without ever submitting hits a 422 telling them to submit or discard.

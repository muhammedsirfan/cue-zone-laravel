# Backend CRUD & Reusable Primitives

Contents: DataTable layer — `app/Support/DataTable/`; Inline cell edit, drag reorder, bulk delete, export; Detail page & audit trail; Authorization — enum-driven, via `GateHelper`; Model traits — `app/Traits/` & `app/Support/DataTable/`; Helpers — `app/Helpers/`; Email — Brevo mail transport; Requests & validation; Routing conventions — `routes/`.

Reference for the Laravel side. `Example` / `examples` below is a placeholder — substitute your resource name. The **Users** and **Roles** controllers (`app/Http/Controllers/Shared/`) are permanent, real examples of these patterns.

## DataTable layer — `app/Support/DataTable/`

Server-side list endpoints (filter / sort / paginate / global search / range / date-range) built on `spatie/laravel-query-builder`. **Never build ad-hoc pagination for index pages — use this.**

- `HasDataTable` (trait on controllers) exposes:
  - `dataTable(Builder $subject): DataTable` — start a builder: `$this->dataTable(Model::query())`.
  - `reorderResponse(Request $request, string $model, bool $descending = false): JsonResponse` — validates `ids[]` and calls `$model::applyOrder(...)`. Returns 422 on invalid input.
  - `deleteSelected(Request $request, string $model, ?callable $each = null): int` — bulk-deletes the rows whose route key (uuid) is in `ids[]`, running each through `$model->delete()` so events fire. Pass `$each` to clean up files/relations first (e.g. delete an image). Returns the count deleted. Back it with the frontend `bulkDestroyUrl` prop (see `rules/frontend-tables.md`).
- `DataTable` (fluent builder) — chain then call `->toArray()`:
  - `allowedFilters(array)` — pass `Spatie\QueryBuilder\AllowedFilter` (`::partial('col')`, `::exact('col')`).
  - `globalSearch(array $columns)` — OR `LIKE` search across columns via `?filter[search]=`.
  - `rangeFilter(string $column)` — numeric range `?filter[col]=min,max` (open-ended `min,` or `,max`).
  - `dateRangeFilter(string $column)` — date range `?filter[col]=from,to` (Y-m-d).
  - `allowedSorts(array)` — `AllowedSort::field('col')` or plain `'col'`; `defaultSort('-position')`.
  - `allowedIncludes(array)`, `perPageOptions(array, ?int $default)`, `transform(Closure)`.
  - `toArray()` returns `{ rows, meta{currentPage,perPage,lastPage,total,from,to,perPageOptions}, state{filter,tab,sort,page,perPage} }`. `state.tab` echoes the `XDataTable` filter-tab selection (`?tab[col]=value`), which the builder folds into `filter[...]` for whitelisted (allowed) columns only — kept out of `state.filter` so it doesn't count as an active filter. See `frontend-tables.md` → Filter tabs.
  - `toCsv(string $filename, array $columns): StreamedResponse` — streams the full filtered/sorted set (no pagination) as a CSV download, honouring the same query params. `$columns` maps `attribute (dot-notation) => 'Header Label'`. Extract the builder into a shared private method so `index()` (`->toArray()`) and `export()` apply identical filters/sorts.
  - `toXlsx(string $filename, array $columns): BinaryFileResponse` — same, but an Excel workbook via Laravel Excel (`maatwebsite/excel`), streaming rows lazily through `DataTableExport`. Have the controller pick the format from a query param: `$request->query('format') === 'xlsx' ? ->toXlsx(...) : ->toCsv(...)`. Both share the same `$columns` map. `CsvWriter::cell()` normalises each cell.
  - Every `toCsv()` / `toXlsx()` records a `{table}.exported` audit row (format, filter **names**, sort, row count; never the values). Cells and CSV lines come from `CsvWriter`, which escapes a leading `=`, `+`, `-` or `@`.
  - **Queued exports.** To let a table build large exports in the background, write a `QueuedExport` (extend `App\Support\Exports\TableExport`: `key`, `label`, `authorize`, `panels`, `mainUserOnly`, `filters`, `sorts`, `columns`, `row`, `base`), register it in `config/project/exports.php`, have the controller feed its `filters()`/`sorts()` to the `DataTable` and answer `export()` with `$this->exportResponse($request, $definition, $table, 'name')`, and pass `queuedExportKey` to `XDataTable`. Rules that must hold: `panels()` and `mainUserOnly()` mirror the table's route group (panel middleware, `main`) and are checked with `authorize()` through `QueuedExports::permits()` at queue, run and download; the job never uses the request or the session (the query is rebuilt from the stored filters and the requester); `authorize()` is checked when the job runs and again on every download; the file path is `QueuedExports::pathFor()` from the row's uuid and never comes from input; another person's export is a 404. Dates in `row()` go through `DisplayTime`. Reference: `app/Support/Exports/Definitions/{AuditsExport,UsersExport}.php`.
- Filter classes: `Filters/GlobalSearchFilter`, `Filters/RangeFilter`, `Filters/DateRangeFilter`.
- Defaults come from `config/datatable.php` and are shared to the frontend via `HandleInertiaRequests` (`datatable.perPage` / `datatable.perPageOptions`).

Wrap the query in `Inertia::defer()` so the page shell renders first and the table streams in (the frontend `XDataTable` shows a skeleton, keyed by `propKey`):

```php
public function index()
{
    GateHelper::read(ProjectEntity::Examples);

    return Inertia::render('examples/index', [
        'examples' => Inertia::defer(fn (): array => $this->dataTable(Example::query())
            ->allowedFilters([
                AllowedFilter::partial('title'),
                AllowedFilter::exact('status'),
            ])
            ->globalSearch(['title'])
            ->allowedSorts(['position'])
            ->defaultSort('-position')
            ->toArray()),
    ]);
}
```

## Inline cell edit, drag reorder, bulk delete, export

Index tables can edit single cells, drag rows, bulk-delete a selection, and export. Add each action (route + controller method) only when the index uses it. Register custom routes **before** `Route::resource(...)` so `{model}` doesn't capture them (e.g. `examples/export`, `examples/bulk`):

```php
Route::get('examples/export', [ExampleController::class, 'export'])->middleware('throttle:exports')->name('examples.export');
Route::post('examples/reorder', [ExampleController::class, 'reorder'])->name('examples.reorder');
Route::delete('examples/bulk', [ExampleController::class, 'bulkDestroy'])->name('examples.bulk-destroy');
Route::patch('examples/{example}/cell', [ExampleController::class, 'updateCell'])->name('examples.cell');
Route::resource('examples', ExampleController::class)->middleware('precognitive');
```

- **Bulk delete** — `DELETE {resource}/bulk` named `{resource}.bulk-destroy`. Body is `{ ids: [uuid, ...] }`. Guard with `GateHelper::delete`, call `$this->deleteSelected($request, Model::class, $each)`, flash a `Toast`, and `return back();` (so the current filtered view reloads). For a soft-deletable resource the flash carries an Undo action `['label' => 'Undo', 'url' => route(...restore), 'method' => 'patch']` (bulk: `bulk-restore` with `'data' => ['ids' => ...]`, validated `ids.*: uuid`, backed by `HasDataTable::restoreSelected`), and a single `destroy` returns `$this->redirectToList('{resource}.index')` so a delete from the list keeps its filters while one from the record page goes to the index. Back it with the frontend `bulkDestroyUrl` prop.
- **Export** — `GET {resource}/export` named `{resource}.export`. Guard with `GateHelper::read`, then switch on `?format=` to return `->toXlsx(...)` (Excel) or `->toCsv(...)` (default). Back it with the frontend `exportUrl` prop, which renders a CSV/Excel dropdown.
  - **Always `throttle:exports`.** An export is the one read endpoint that walks the whole filtered table, so it is the cheapest way to load the database. Every export route in the codebase carries it.
  - Build the query with the **same** `dataTable()` call `index()` uses, so what downloads matches what is on screen — filters, sort and all. Rows stream (`cursor()` via `DataTableExport`), so the size of the result set is not the constraint; the query cost is.
  - **Never hand-build cells.** `CsvWriter::cell()` prefixes a `'` to anything starting `=`, `+`, `-` or `@`, including after leading whitespace. A spreadsheet executes those on open, so a user who names themselves `=HYPERLINK(...)` otherwise runs a formula inside an administrator's export. `tests/Feature/DataTable/ExportSafetyTest.php` pins the behaviour, negative numbers and `-` placeholders included.
- **Cell edit** — `PATCH {resource}/{model}/cell` named `{resource}.cell`. Validate the `field` against a whitelist and `value` against per-field rules with `Validator::make`; return `response()->json(['value' => $model->fresh()->{$field}])` (or `422` with `errors`).
- **Reorder** — `POST {resource}/reorder` named `{resource}.reorder`. Body is `{ ids: [uuid, ...] }`. Delegate to `$this->reorderResponse($request, Model::class, descending: true)`. Use `descending: true` when the table sorts by `-position` (top row = largest slot, so order survives refresh).

## Detail page & audit trail

`show()` renders a read-only view. Because every model `use`s `Auditable` (owen-it/laravel-auditing), surface its history from the same action so the page can render an activity/audit card:

```php
use OwenIt\Auditing\Contracts\Audit as AuditContract;

public function show(Example $example)
{
    GateHelper::read(ProjectEntity::Examples);

    $audits = $example->audits()->with('user')->latest('id')->limit(10)->get();

    return Inertia::render('examples/show', [
        'example' => $example,
        'audits' => $audits->map(fn (AuditContract $audit): array => [
            'event' => $audit->event,                 // created | updated | deleted | restored
            'user_name' => $audit->user?->name ?? 'System',
            'modified' => $audit->getModified(),      // ['col' => ['old' => .., 'new' => ..], ...]
            'created_at' => $audit->created_at?->toIso8601String(),
        ]),
    ]);
}
```

- Order by `id` (not `created_at`) for a stable newest-first list — same-second events tie on timestamp.
- `getModified()` returns only the changed columns with `old`/`new` (on `created`, `old` is absent). To show "created by / last updated by", pull the first `created` and first `updated` audit from the set.
- **Console auditing is ON** (`config('audit.console') === true`), so queued jobs and scheduled commands are recorded too. Audit `url` stores only the command name, never its arguments (`App\Support\Audit\CommandSafeUrlResolver`) — arguments can carry secrets.
- **Never let a secret reach the trail.** `$hidden` does _not_ apply to auditing unless `config('audit.strict')` is on. Both layers are enabled: `audit.strict => true`, a global `audit.exclude`, and `$auditExclude` on `User`. Any new model with a token/secret column must add it to its own `$auditExclude`, since a model-level list **replaces** the global one.
- **The causer is the impersonator, not the impersonated account** (`App\Support\Audit\ImpersonationAwareUserResolver`), and the audit is tagged `impersonating:{id}` so both identities survive.
- **Events that are not attribute changes** — role/permission grants (pivot writes), impersonation, and authentication — are recorded by the listeners in `app/Listeners/Log*.php` via `App\Support\Audit\SecurityAudit`, and tagged `security`. Privilege grants only reach those listeners because `config('permission.events_enabled')` is `true`. Anything similarly security-relevant that Eloquent cannot see belongs there too.
- **Retention** — `audits:prune` runs daily (`config('audit.retention')`): routine changes are kept 90 days, `security`-tagged rows 365.

## Authorization — enum-driven, via `GateHelper`

The permission-string layer below is one of several. Panels (`panel:`), main-user gating (`main`), built-in vs. dynamic roles, the `Gate::before` super-admin, and delegation/de-escalation are all in **`rules/panels-and-roles.md`** — read it before adding a route or anything role/user related.

- Every controller action starts with `GateHelper::read|create|update|delete|access|manage(ProjectEntity::X)` (`FoundationEntity::X` for a resource the starter ships). It calls `Gate::authorize("{action}.{entity}")` and throws 403 automatically. Never inline raw permission strings. (The `admin` role bypasses all gates via `Gate::before` — the super-admin.)
- `app/Enums/ProjectEntity.php` — one `case` per resource (value = kebab table name). `actions()` returns the allowed `ActionEnum`s (default = create/read/update/delete; `Dashboard` = Access; `System` = Manage). `isDelegatable()` marks task entities a main user may grant to sub-roles (see panels-and-roles).
- `app/Enums/ActionEnum.php` — Create/Read/Update/Delete/Access/Manage; `ActionEnum::common()` = CRUD.
- `app/Enums/PermissionEnum::all()` — flattens every entity×action into `"{action}.{entity}"`-style names (e.g. `read.users`). This is the single source of truth consumed by `PermissionsSeeder`, which creates permissions, prunes stale ones, and seeds every built-in role (`FoundationRole` + `ProjectRole`, resolved by `App\Support\Roles`) with its code-defined permission set. Add a resource → add an `FoundationEntity` / `ProjectEntity` case → re-seed.
- `app/Console/Commands/ExportPermissionsEnum.php` (`php artisan export:permissions`) mirrors the enums into `resources/js/lib/permissions.ts` so the frontend `Entity`/`Action`/`Panel` maps stay in sync.
- Permissions are shared to React through `HandleInertiaRequests::share()` as `auth.permissions` / `auth.roles` / `auth.panel`.

## Model traits — `app/Traits/` & `app/Support/DataTable/`

- `HasUuid` — auto-fills a UUIDv7 on create and makes `uuid` the route key (`getRouteKeyName(): 'uuid'`). Adds `findByUuid()` / `scopeWhereUuid()`. Use on anything exposed in URLs.
- `HasStatus` — adds `status` to fillable and `scopeActive()` / `scopeStatus()` (uses `StatusEnum`). Column: `tinyInteger('status')->default(1)`.
- `Reorderable` — persisted drag ordering via a `position` column. Auto-appends new rows to the end; `applyOrder(array $ids, bool $descending)` reshuffles only the given subset by their existing slots, keyed by the model's route key (uuid). Requires `unsignedInteger('position')`.
- `BroadcastsToEntity` — broadcasts create/update/delete onto the entity's shared `entity.{entity}` channel so list screens stay live without polling. Implement `broadcastEntity()`. See `rules/realtime.md`.
- `HasPersonalData` — makes a model with a `user_id` exportable and erasable. Needs the two contracts and a `config/project/privacy.php` entry, and the erasure tier is an asymmetric call. See `rules/audit-and-privacy.md`.
- Models also `implements AuditableContract` + `use Auditable` (owen-it/laravel-auditing) and `use SoftDeletes` — keep both when following the pattern.

Typical model:

```php
final class Example extends Model implements AuditableContract
{
    use Auditable, HasFactory, HasStatus, HasUuid, Reorderable, SoftDeletes;

    protected $fillable = ['title', 'body', 'status', 'position'];

    protected function casts(): array
    {
        return ['status' => 'integer', 'position' => 'integer'];
    }
}
```

## Helpers — `app/Helpers/`

- `Toast::success|error|warning|info(string, ?array $action)` — flash a toast to Inertia; the frontend `useFlashToast` hook renders it (Base UI toast, via `@/lib/toast`). Call after writes, then `redirect()->route('x.index')`.
  - The optional `$action` is `['label' => 'View products', 'url' => route('products.index')]` and renders a button on the toast that navigates there. Only a destination crosses the wire — a flashed callback is impossible — so anything richer than "go here" belongs in a client-side `toast.*` call instead.
  - `bootstrap/app.php` flashes the 419 (expired session) toast through this same helper; do not hand-roll `Inertia::flash('toast', [...])` anywhere, or the payload shapes drift.
- `FileHelper` — file handling. **All uploads use the async direct-upload path** below; there is no synchronous "store on submit" helper.
  - **Store the `disk:path` reference these methods RETURN, never `url()`'s output.** A resolved URL breaks when `APP_URL` or a CDN domain moves, and a private-disk file has no stable URL (its URL is signed per request). Resolve at render time with an accessor (`Product::imageUrl`) and send `*_url` to the frontend alongside the raw reference the form submits back.
  - `promote(?value, type, ?userId, disks = null)` — the direct-upload path. A `store()`/`update()` receives a `file_token`, not a raw file. Moves `uploads/tmp/{token}/{file}` → `uploads/{type}/{token}/{file}` on every requested disk and returns a reference per disk: a bare string for one disk, a `disk => reference` map for several. The destination is a CALL-SITE argument, not a property of the type — two forms can send the same type to different disks, and adding a destination means adding a disk to `config/filesystems.php`. Promotion is DESTRUCTIVE (it deletes the staged file + `temporary_files` row), so pass every disk to ONE call; a second call finds nothing. Pass `$userId` for **ownership** — a leaked/guessed token can't be claimed. An already-stored reference (unchanged on edit) is returned untouched; anything that is not a reference of ours (external URL, traversal, unknown disk) → `null`. On `update()`, delete the old file when `$new !== $model->image`.
  - `promoteToPublic()` / `promoteToPrivate()` — sugar for the two common destinations.
  - `promoteMany(array, type, ?userId, disks)` — the list form (e.g. mail attachments, promoted PRIVATE).
  - `thumbnail(reference, width, ?height, disks)` — a DERIVATIVE stored beside the original as `{name}_{w}x{h}.{ext}`; same return shape. Not an entry in `disks`.
  - `url(?reference)` — public disk → direct URL, otherwise a short-lived signed route. **Render only.**
  - `find(?reference): ?StoredFile` / `path(?reference)` / `delete(?reference)` — read a file back, or remove it plus its `stored_uploads` row.
  - `sanitizeHtml(?html)` — HTMLPurifier tag/attribute allowlist. Editor bodies are sanitized on WRITE, which is what makes `dangerouslySetInnerHTML` safe at the render sites.
  - `promoteImagesInHtml(html, type, ?userId, disks)` / `deleteRemovedPromotedImages(prev, cur, type, ?userId)` — the editor equivalent: rich-text (`XFormEditor`) images upload on insert and embed the staged URL; on submit this promotes each owner-scoped, DB-tracked token, rewrites the `src` to a real URL, and sanitizes. Use type `"editor"`. Pass `$userId` to the delete helper — it scopes removal to uploads that user made, so pasting someone else's image URL in and removing it cannot delete their file.
  - `processImage(StoredFile, ?maxW, ?maxH, optimize)` — strip metadata (EXIF/GPS/XMP/IPTC, PNG text chunks) by re-encoding with GD after applying EXIF orientation, downscale (aspect preserved, never upscaled) + compress, in place. Works on any disk: a remote file is pulled to a temp file, processed, written back.
- **Direct/temporary uploads** — files upload up-front via `POST /internal/upload` (route name `upload`, `UploadController`, session-auth + CSRF under the `web` group, `throttle:uploads`). It takes `file` + `type`; `type` selects a rule set from **`config/uploads.php`**. Those rules MUST keep `extensions` and `dimensions` alongside `mimes`/`mimetypes`: mime rules inspect CONTENTS only, so without `extensions` a real PNG named `evil.html` passes and is served as HTML from our own origin, and `max:` caps bytes so only `dimensions` stops a decompression bomb. The stored filename's extension comes from the type's allowlist, never the client. Files are staged on the **private** disk at `uploads/tmp/{token}/{file}` with a `temporary_files` row, and the returned `url` is a short-lived signed, owner-scoped link — a staged upload is never world-readable. Returns `{ file_token, filename, url, size }` (403 when the type sets a `permission` the user lacks, 422 on invalid type/file, or once a user holds `uploads.max_pending_per_user` unclaimed files). The owning form submits the `file_token`. `php artisan app:prune-temporary-files` (scheduled daily) wipes temp folders + rows older than `config('uploads.prune_after_hours')` (24h). Frontend side: `XFormFileInput` — pass `previewUrls` (`{ [reference]: url }`) so an existing file can be previewed, since the browser cannot resolve a reference.
- `GateHelper` — see Authorization above.

## Email — Brevo mail transport

Transactional email goes through Brevo (`api.brevo.com`), integrated as a custom Symfony Mailer **transport** registered under the `brevo` driver. Because it's a real mail transport, `MAIL_MAILER=brevo` routes every `Mail::send()`, Mailable, and mailed notification (`toMail()`) through Brevo — send email the standard Laravel way, don't hit the API directly.

- `app/Mail/Transport/BrevoTransport.php` — the transport. Converts the outgoing Symfony `Email` (sender, to/cc/bcc, reply-to, subject, HTML/text, base64 attachments, custom `X-*` headers) into Brevo's `POST /v3/smtp/email` payload; wraps failures in `TransportException` so failover mailers / queue retries work, and records the returned `messageId`.
- Registered in `App\Providers\FoundationServiceProvider::configureMailTransports()` via `Mail::extend('brevo', …)`. Change it there rather than re-registering the driver in your own `AppServiceProvider`.
- Config: `config/mail.php` → `mailers.brevo` (`transport`, `key`, `endpoint`); env `BREVO_API_KEY` (and `MAIL_MAILER=brevo`). The from address/name come from the global `mail.from` (`MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME`).
- Send with normal Laravel primitives: Mailables (`php artisan make:mail`), `Notification` classes returning `['mail']` from `via()`, or `Mail::to()->send()`. Queue by `implements ShouldQueue` on the Mailable / notification. `config/backup.php` routes spatie/laravel-backup notifications through the `mail` channel, which now delivers via Brevo.

### Branded mail layout

Every mail renders through the published components in `resources/views/vendor/mail/{html,text}`; write a mail as `<x-mail::message>` (Markdown) or, for trusted HTML such as a campaign body, `<x-mail::layout>` directly, and never hand-write a page.

- Brand: `config('mail.brand')` (`MAIL_BRAND_NAME`, `MAIL_BRAND_COLOR`, `MAIL_LOGO_URL`, `MAIL_FOOTER_ADDRESS`, `MAIL_SUPPORT_EMAIL`), read through `App\Support\Mail\Brand` so the colour is a valid hex and the logo URL is absolute. The theme is `html/themes/foundation.css`; replace `public/images/email/logo@2x.png` with the project logo (a PNG, because many clients cannot show SVG).
- `message`, `layout` take `preheader`, `reason` (the footer's "why you got this", default `mail.reason.account`), `unsubscribe-url` and `sent-at`. A consent-based mail passes its own reason and the signed unsubscribe link.
- `<x-mail::code :code :label>` shows a code large; keep the code out of the subject and the preheader.
- `<html lang dir>` follow `app()->getLocale()`. A notification to a model implementing `HasLocalePreference` (`User`, `Customer`) is built in the recipient's language, so wording goes in `lang/{en,ar}/mail.php`, not in the view.
- Every mailed notification without its own view uses `vendor/notifications/email.blade.php`. A project reset email extends the abstract `App\Notifications\ResetPassword`.
- `GET /dev/mail-previews` renders every mail with sample data in each locale (404 outside local, staging, testing). Register a new mail in `App\Support\Mail\MailPreviews`, and add a case to `tests/Feature/Mail/BrandedMailTest.php`.

## Requests & validation

- Base class `app/Http/Requests/BaseFormRequest.php`. Reusable rule traits live in `app/Http/Requests/Concerns/` (`PasswordValidationRules`). Resource routes use the `precognitive` middleware so `XForm` gets live field validation; Precognition runs only Form Request rules, so the Form Request is the authoritative validation and controllers do not call `validate()`.

## Routing conventions — `routes/`

- `web.php` requires, in order: `public.php` (guest surface), `shared.php` (the `auth` group holding logout, impersonation, uploads, file serving and the **unprefixed** settings every panel shares), then one file per panel from `routes/panels/`.
- Each panel file is self-contained and owns its own group, e.g. `routes/panels/admin.php` (`prefix('admin')->name('admin.')->middleware(['auth','panel:admin'])`) and `routes/panels/staff.php`. **Adding a panel = adding one file there and requiring it in `web.php`** — no other route file changes.
- Register custom `reorder`/`cell`/`bulk`/`export` routes **before** `Route::resource(...)` so they aren't captured by `{model}`. Roles/users management resources go inside a nested `->middleware('main')` group. Prefer named routes everywhere; names are panel-prefixed (`admin.examples.index`). Full model: `rules/panels-and-roles.md`.

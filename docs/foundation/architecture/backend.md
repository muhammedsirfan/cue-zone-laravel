# Backend architecture

How the Laravel half fits together. For the conventions you follow when adding a feature — the DataTable layer, permissions, the golden path for a resource — see `.ai/skills/project-conventions/`, which agents load automatically.

## Entities, roles and panels

Three concepts drive authorization, and each is split across a foundation enum and a project enum behind a contract:

| Contract | Foundation | Project | Resolver |
| --- | --- | --- | --- |
| `App\Contracts\Entity` | `FoundationEntity` | `ProjectEntity` | `App\Support\Entities` |
| `App\Contracts\Role` | `FoundationRole` | `ProjectRole` | `App\Support\Roles` |
| `App\Contracts\Panel` | `FoundationPanel` | `ProjectPanel` | `App\Support\Panels` |

Each contract extends `BackedEnum`, so `$entity->value` works everywhere and callers pass enum cases exactly as before. Anything that needs the whole set — the permission matrix, the broadcast channel, the frontend export — goes through the resolver rather than naming one enum.

An **entity** is something permissions are granted over; its `actions()` drive the permission matrix and `isDelegatable()` decides whether a main user may hand it to a sub-role. A **panel** is a surface a user lands on after login, with its own navigation and route prefix. A **role** belongs to exactly one panel, and a user inherits their panel from their single role.

`Role::$panel` is cast by `App\Casts\AsPanel`, which resolves across both enums and reads an unknown value back as `null` — so retiring a panel cannot break every read of the roles table.

## Authorization

`GateHelper::read|create|update|delete|access|manage(Entity)` is the only way controllers authorize. It builds the permission name (`read.users`) and defers to the gate, so permission strings are never scattered through controllers.

Above that sit two middleware: `panel:<name>` isolates a panel's routes, and `main` restricts management routes to built-in role holders. The super-admin short-circuits every gate via `Gate::before` in `FoundationServiceProvider`.

Record-level rules live in policies (`RolePolicy`, `UserPolicy`), which enforce the de-escalation rule: you may only act on roles and users below your own level, within your own panel.

## Service providers

`FoundationServiceProvider` holds the framework wiring — defaults, authorization, the Brevo mail transport, Inertia history encryption and the error page, backup retention, push-failure handling, and the security audit listeners. It is registered in `bootstrap/app.php` so it boots before `bootstrap/providers.php`, which the project owns.

`AppServiceProvider` ships empty. Project bindings, policies and listeners go there.

Its `register()` calls `App\Support\ProjectConfig::merge()`, which folds `config/project/*` into the foundation's config before anything reads it.

## Configuration

Laravel loads nested config directories with dotted keys, so `config/project/uploads.php` is `config('project.uploads')`. Project upload types and campaign channels are declared there and merged over the foundation's at boot. Entries replace wholesale rather than merging key by key: a half-overridden upload type would validate against a mix of both rule sets.

A single value works the other way round: the foundation file holds it with an env default, and the project file replaces it when it is not `null` (`false` and `0` are decisions, `null` is "not set"). Those are `appearance.default`, `appearance.chrome.light`, `appearance.chrome.dark`, `security.staff_password_reset`, `privacy.notice.regulator` and `privacy.notice.contact.designation`; `mobile.rate_limits` and `privacy.minimum_retention` merge key by key. A client-only value (`menu.collapsedLogo`, `themeColor`) lives in `resources/js/config/app.ts` instead.

The rule this follows: **a foundation registry reads config, never a constant array a project would have to edit.** `CampaignChannelManager` is the worked example — adding an SMS channel is a config entry plus a class.

## Routes

| File | Owner |
| --- | --- |
| `routes/foundation/{public,shared,admin,api,console}.php` | foundation |
| `routes/web.php`, `routes/api.php`, `routes/console.php` | project (manifests) |
| `routes/panels/<panel>.php` | project |

The foundation's admin file and the project's both declare a group with the `admin` prefix; they compose. `admin.dashboard` is a contract — `FoundationPanel::Admin->home()` names it — so the project's panel file must keep that route name.

## Seeding

`FoundationSeeder` brings the permission set, the built-in roles and the super-admin. `DatabaseSeeder` is the project's list and calls it first.

`PermissionsSeeder` derives everything from `PermissionEnum::all()` and `Roles::all()`, and prunes permissions that no longer exist — so removing an entity case and re-seeding cleans up after itself.

## File uploads

Uploads are async: the browser POSTs to `/api/upload` the moment a file is picked, the server stages it on a **private** disk and returns a `file_token`, and the owning form submits that token. `App\Helpers\FileHelper` promotes it.

```php
// One call per token — promotion is destructive, so pass every disk at once.
$refs = FileHelper::promote($token, type: 'products', userId: auth()->id(), disks: ['public', 's3']);

$product->image     = $refs['public'];   // "public:uploads/products/{uuid}/bottle.jpg"
$product->image_cdn = $refs['s3'];
$product->thumbnail = FileHelper::thumbnail($refs['public'], width: 300);
```

**Store the `disk:path` reference these methods return — never the output of `FileHelper::url()`.** A resolved URL breaks when `APP_URL` or a CDN domain changes, and a file on a private disk has no stable URL at all (its URL is signed per request). Resolve at render time instead, e.g. via an accessor:

```php
protected function imageUrl(): Attribute
{
    return Attribute::get(fn () => FileHelper::url($this->image));
}
```

The destination is a call-site argument, not a property of the upload type, so adding a new one means adding a disk to `config/filesystems.php` — no code here changes. `config/uploads.php` holds only what is intrinsic to the file: rules, allowed extensions, dimension caps and image post-processing.

Rich-text bodies are sanitized on write with HTMLPurifier (`FileHelper::sanitizeHtml()`), so what is stored is already safe to render.

Images use `spatie/image` for manipulation and `spatie/image-optimizer` for post-save optimization when the required server binaries are available.

### Image pipeline binaries

The image pipeline needs the `exif` and `gd` PHP extensions. `spatie/image-optimizer` additionally shells out to whichever optimizer binaries it finds — `jpegoptim`, `optipng`, `pngquant`, `gifsicle`, `webp`, `libavif-bin`, `svgo`. If one is missing, uploads still work and only that optimization step is skipped.

Both are installed by step 1 of [Production setup](#production-setup-debian-13). If you switch to another Spatie image driver later, install the matching PHP extension for it.

### Security notes

- Validation lives in `config/uploads.php`, applied by `UploadController` before anything is stored. Each type must keep `extensions` and `dimensions` alongside `mimes`/`mimetypes`: mime rules inspect file CONTENTS only, so without `extensions` a real PNG named `evil.html` passes and is then served as HTML from our own origin, and `max:` caps bytes, so only `dimensions` stops a decompression bomb.
- Stored filenames take their extension from the type's allowlist, never from the client.
- Promote to the private disk (`FileHelper::promoteToPrivate()`, or `disks: 'local'`) for files that should not be web-accessible; they are served only through the signed, expiring `files.show` route.
- Staged uploads are always private and previewed through a signed, owner-scoped link. There is no setting that makes them public.
- Register third-party storage adapters with `Storage::extend()`, then name the disk at the call site: `FileHelper::promote($token, $type, $userId, disks: 'my-cdn')`.

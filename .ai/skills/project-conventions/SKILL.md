---
name: project-conventions
description: "Supplies the foundation's reusable building blocks so a feature uses them instead of hand-rolled code: a server-side DataTable layer (app/Support/DataTable), enum-driven permissions (Entity contracts/ActionEnum + GateHelper), UUID/status/reorder model traits, Toast + FileHelper helpers, and a custom `x/` React component library (XForm + XForm* fields, XDataTable, XPage, editable table cells) wired to Inertia + Precognition + Wayfinder. Use when building, extending or reviewing any feature in this application: a CRUD resource (model + controller + migration + Inertia pages), a list/index page with filtering/sorting/pagination/inline-edit/drag-reorder/export, a create/edit form, permissions, file uploads, or a React page wired to a Laravel controller."
license: MIT
metadata:
  author: template
---

# Project Conventions

This codebase is built on **urbanhub/laravel-foundation** and ships opinionated, reusable primitives on both the backend (Laravel 13) and the frontend (Inertia v3 + React 19 + shadcn). These are starting guidelines — when the codebase already does something a certain way, follow that.

**The #1 rule: reuse, don't reinvent.** Before writing a table, form, permission check, file upload, or CRUD controller, use the primitives below and match the closest existing sibling file.

**The #2 rule: keep your own things apart from the starter's code.** Every file is yours to edit, but a project's names live in the `Project*` seams so a later template fix can be ported by hand. See `docs/foundation/starting.md`.

**Where your own things go.** Never put a project-specific name in a `Foundation*` file:

| Yours | Not |
| --- | --- |
| `app/Enums/ProjectEntity.php` | `FoundationEntity` |
| `app/Enums/ProjectPanel.php`, `ProjectRole.php` | `FoundationPanel`, `FoundationRole` |
| `config/project/uploads.php` | `config/uploads.php` |
| `config/project/campaigns.php` | `config/campaigns.php` |
| `routes/panels/<panel>.php` | `routes/foundation/*` |
| `resources/js/config/{app,nav,panels}.ts` | `resources/js/lib/foundation-nav.ts` |
| `database/seeders/DatabaseSeeder.php` | `FoundationSeeder` |
| `app/Providers/AppServiceProvider.php` | `FoundationServiceProvider` |

Code that needs _all_ entities, roles or panels goes through the resolvers — `App\Support\Entities`, `Roles`, `Panels` — never one enum.

**Reference modules.** **Users** (dialog-based CRUD) and **Roles/Permissions** (a form with a permission matrix) are permanent parts of the starter — use them as the canonical examples.

The template also carries a **demo**: a Products resource and a Staff persona exercising every feature end to end (datatable filters, inline-cell edit, drag reorder, file/image upload, rich text, bulk delete, CSV/Excel export, a second panel, delegation). Copy from it freely; never depend on it. `foundation:init` deletes it, and the CI `starter` job proves what is left lints and passes. In a project it is already gone.

## Stack

- Backend: PHP 8.4, Laravel 13, Inertia Laravel v3, custom session auth (`AuthenticatedSessionController`, no Fortify), Spatie Permission, spatie/laravel-query-builder, maatwebsite/excel (exports), owen-it/laravel-auditing, spatie/laravel-backup, laravel/reverb (broadcasting), Wayfinder, Telescope, Pest v5.
- Frontend: React 19, `@inertiajs/react` v3, TailwindCSS v4, shadcn/ui, TanStack Table, CASL, `@laravel/echo-react` (realtime).
- Package manager: **pnpm** — always use `pnpm` (and `pnpm dlx`), never `npm`/`npx`/`yarn`. Scripts: `pnpm run dev` / `pnpm run build`; add deps with `pnpm add` (needs approval — see Non-negotiables).
- Formatting: `vendor/bin/pint --dirty --format agent` (PHP), `pnpm dlx ultracite fix` (TS/JS).

## Architecture at a glance

| Concern | Reuse this | Details |
| --- | --- | --- |
| List/index endpoint | `HasDataTable` trait + `DataTable` builder | `rules/backend-crud.md` |
| Authorization | `GateHelper::{read,create,update,delete}(FoundationEntity::X)` + `panel:`/`main` middleware | `rules/backend-crud.md`, `rules/panels-and-roles.md` |
| Permissions definition | `FoundationEntity` / `ProjectEntity` + `ActionEnum` → `PermissionEnum::all()` | `rules/backend-crud.md` |
| Panels / built-in roles / delegation | `FoundationPanel` / `ProjectPanel`, `FoundationRole` / `ProjectRole` (code-defined), sub-role delegation, `EnsurePanelAccess`/`EnsureMainUser` | `rules/panels-and-roles.md` |
| Model identity/behavior | `HasUuid`, `HasStatus`, `Reorderable` traits | `rules/backend-crud.md` |
| Audit trail (who/when/changes) | model `Auditable` trait → `$model->audits()` + `getModified()`; `SecurityAudit::record()` for non-attribute events | `rules/audit-and-privacy.md` |
| Personal data / erasure | `ErasesPersonalData` + `ExportsPersonalData` + `HasPersonalData`, registered in `config/project/privacy.php` | `rules/audit-and-privacy.md` |
| Detail / view pages | `XPage` + shadcn `Card`s (record details + audit-trail card) | `rules/frontend-tables.md` |
| Flash messages | `Toast::success()/error()/warning()/info()` | `rules/backend-crud.md` |
| File / image uploads | `XFormFileInput` → staged token → `FileHelper::promote…()` in the controller; store the `disk:path` reference, never a URL | `rules/uploads-and-editor.md` |
| Rich text | `XFormEditor` (Tiptap); `promoteImagesInHtml()` + `deleteRemovedPromotedImages()` own the image lifecycle | `rules/uploads-and-editor.md` |
| Transactional email | `MAIL_MAILER=brevo` → `BrevoTransport`; send Mailables / `toMail()` notifications the standard way | `rules/backend-crud.md` |
| Frontend routes/actions | Wayfinder imports from `@/generated/routes/*` and `@/generated/actions/*` (custom path!) | see Wayfinder note below |
| Forms | `XForm` + `XForm*` field components | `rules/frontend-forms.md` |
| Small create/edit form | `XFormSheet` + `useXFormSheet` | `rules/frontend-forms.md` |
| Create-form autosave | `XFormAutosave` + `XFormDraftNotice` + `ResumesDrafts` | `rules/frontend-forms.md` |
| Page header actions | `XPage` slot: forms and titled `XDataTable`s portal into it | `rules/frontend-forms.md` |
| List pages / data tables | `XPage` + `XDataTable` (+ `bulkDestroyUrl`, `exportUrl`) + editable cells | `rules/frontend-tables.md` |
| Deferred prop loading | `XDeferred` (smooth crossfade; use instead of Inertia `<Deferred>`) | see Motion note below |
| Dashboard widgets | `XStatCard`, `XChartCard` + `XAreaChart` (`@/components/x/dashboard/`, dependency-free) | see below |
| Frontend permission checks | `useAbility(Entity.X)` / `Entity`+`Action` from `@/lib/permissions` | `rules/frontend-tables.md` |
| Realtime / WebSockets | `BroadcastableEvent` base + `App.Models.User.{id}` channel + `@/hooks/use-realtime` (Reverb + Echo) | `rules/realtime.md` |
| Push notifications (FCM) | `FcmService` + `DeviceAudience` + `PushMessage` (`app/Support/Fcm/`), `UserDevice` registry, campaign send job | `rules/push-and-pwa.md` |
| Campaigns / in-app inbox / opt-outs | `CampaignChannel` implementations via `config/campaigns.php`, per-channel `CampaignChannelDelivery` rows, `(channel × category)` preferences | `rules/notifications.md` |
| PWA (installable + offline) | one root-scoped `public/sw.js` (also FCM's background handler), `manifest.webmanifest`, `use-install-prompt` | `rules/push-and-pwa.md` |
| AI agent tools (WebMCP) | `useAppTool` (`@/hooks/use-app-tool`) over `use-webmcp-tool`; page-scoped tools in the page, app-wide in `x/webmcp/app-tools.tsx` | `rules/webmcp.md` |
| Motion / animation | `motion/react` (never bare `framer-motion`); short (~0.15–0.25s) + `useReducedMotion()`-guarded | see Motion note below |
| Security hardening | nonce-based CSP (`AddContentSecurityPolicy` + `config/security.php`), `encryptHistory()`, production-only password + destructive-command rules | `rules/security.md` |
| Auth, settings, appearance | hand-rolled session auth (no Fortify), `EnsureUserIsActive` / `AuthenticateSession` / `password.confirm`, settings layout, appearance cookie | `rules/auth-and-settings.md` |
| Scheduling, retention, observability | `routes/foundation/console.php` (hygiene always on, retention gated on `privacy.enabled`), long-queue routing, Telescope/Debugbar/Pail | `rules/scheduling-and-ops.md` |
| Browser / E2E tests | `visit()` from `pest-plugin-browser`, `tests/Browser/`, `browser` group, a local gate (not run in CI) | `rules/browser-testing.md` |
| App shell, layouts, error states | `XPage`, the three layouts, ⌘K palette sharing `useNavItems()`, `Toast::` + transport toasts, styled error pages | `rules/app-shell.md` |
| RTL and UI translations | `Direction::of()`, `useDirection()`, `useT()`, logical Tailwind classes | `rules/i18n-and-rtl.md` |
| Scheduled + on-demand backups | spatie/laravel-backup behind `Settings › Backups` (`BackupController`, `BackupSetting`, `RunBackupJob`) | see Backups note below |

## Golden path — add a CRUD resource

End-to-end recipe. `Example` / `examples` below is a placeholder — substitute your resource name.

1. **Model + migration** — `php artisan make:model Example --migration --factory --seeder`.
   - Migration: include `$table->id(); $table->uuid()->unique();`, your columns, and (when the resource is orderable) `$table->unsignedInteger('position')->default(0)->index();` plus `$table->tinyInteger('status')->default(1)->comment('1: Active, 0: Inactive')->index();`, then `$table->timestamps(); $table->softDeletes();`.
   - Model: `final class Example extends Model implements AuditableContract` and `use Auditable, HasFactory, HasStatus, HasUuid, Reorderable, SoftDeletes;` — set `$fillable` and a `casts()` method. Drop `Reorderable`/`position` if the resource isn't drag-orderable.

2. **Permissions** — add `case Examples = 'examples';` to `app/Enums/ProjectEntity.php` — **never** to `FoundationEntity`, which came with the starter. Fill in `label()`, `group()` and `description()` for the new case so it displays correctly in the role permission form. Its default `actions()` gives create/read/update/delete, and `isDelegatable()` decides whether a main user may grant the resource to sub-roles (task entities only — see `rules/panels-and-roles.md`). Regenerate the frontend `Entity` map with `php artisan export:permissions` (writes `resources/js/lib/permissions.ts`). Re-seed with `php artisan db:seed --class=PermissionsSeeder` (names come from `PermissionEnum::all()`; it also syncs the built-in `FoundationRole` / `ProjectRole` roles).
   - Optional: make it searchable from ⌘K — add a `SearchSource` and register it in `config/project/search.php`. It is gated by the new entity's read permission. See `rules/app-shell.md` → Record search.

3. **Controller** — one folder per panel: `app/Http/Controllers/Admin/ExampleController.php` (or `Staff/`, or `Shared/` when one controller serves several panels), `final`, extends base `Controller`, `use HasDataTable;`. Guard every action with `GateHelper::...(ProjectEntity::Examples)`. Build `index()` with `Inertia::defer(fn () => $this->dataTable(Example::query())->...->toArray())`. Add `updateCell()` (inline edit), `reorder()` (drag), `bulkDestroy()`, and `export()` only if the index uses them. See `rules/backend-crud.md` for the full shape.

4. **Routes** — one file per panel under `routes/panels/`, which the project owns. An admin resource goes in `routes/panels/admin.php`; each file declares its own `Route::prefix(...)->name(...)->middleware(['auth', 'panel:...'])` group, composing with the foundation's group of the same prefix in `routes/foundation/`. Never add a project resource to `routes/foundation/*`. Register custom routes BEFORE the resource route so they aren't shadowed:

   ```php
   Route::get('examples/export', [ExampleController::class, 'export'])->name('examples.export');
   Route::post('examples/reorder', [ExampleController::class, 'reorder'])->name('examples.reorder');
   Route::delete('examples/bulk', [ExampleController::class, 'bulkDestroy'])->name('examples.bulk-destroy');
   Route::patch('examples/{example}/cell', [ExampleController::class, 'updateCell'])->name('examples.cell');
   Route::resource('examples', ExampleController::class)->middleware('precognitive');
   ```

   The route name is panel-prefixed (`admin.examples.index`). Roles/users management resources go inside a nested `->middleware('main')` group (main users only). Routes bind by UUID (via `HasUuid::getRouteKeyName()`). Redirect after writes with `route($request->user()->panelRouteName('examples.index'))` if the controller is shared across panels, else the panel-qualified name. Regenerate Wayfinder — see the note below. See `rules/panels-and-roles.md` for the full panel/role model.

5. **Navigation + uploads** — add the sidebar entry to `resources/js/config/nav.ts` (spread the foundation's groups from `@/lib/foundation-nav` around your own items), and any upload type to `config/project/uploads.php`. Both are project-owned; the foundation's equivalents are not.

6. **Inertia pages** — under `resources/js/pages/examples/`:
   - `index.tsx` — `XPage` + `XDataTable` (columns, actions, editable cells). See `rules/frontend-tables.md`.
   - `add.tsx` / `edit.tsx` — thin wrappers rendering a shared `_components/form-page.tsx` built with `XForm` + `XForm*` fields. See `rules/frontend-forms.md`.
   - `show.tsx` (optional) — a read-only detail page for the table's `view` action: `XPage` + shadcn `Card`s, commonly record details on the left and an **audit-trail** card on the right. Back it with a `show()` controller action that returns the model plus its `audits()`. See `rules/backend-crud.md` → Detail page & audit trail and `rules/frontend-tables.md` → Detail / show page.
   - Import route helpers from the panel-prefixed module, e.g. `@/generated/routes/admin/examples`, never hardcode URLs. Pages shared across panels pick the module at runtime via `usePanelRoutes()` — see `rules/panels-and-roles.md`.

7. **Tests** — every change needs a Pest feature test (read `testing-best-practices`). Use factories. Run `php artisan test --compact --filter=Example`.

8. **Finalize** — `vendor/bin/pint --dirty --format agent`, and `pnpm dlx ultracite fix`.

## Wayfinder — custom output path (important)

Wayfinder is configured to generate into **`resources/js/generated`** (via the `wayfinder()` plugin's `path` option in `vite.config.ts`, with `formVariants: true`). Import from `@/generated/routes/*` and `@/generated/actions/*`.

- Normally you don't run anything — the Vite plugin regenerates on `pnpm run dev` / `pnpm run build`.
- If you must regenerate via the CLI, **always pass the path**, or it writes to the default location (`resources/js/actions` + `resources/js/routes`) and creates a **duplicate** Wayfinder folder:
  ```bash
  php artisan wayfinder:generate --path="resources/js/generated" --with-form
  ```
  (`--with-form` matches the plugin's `formVariants: true`.) If a stray `resources/js/actions` or `resources/js/routes` appears, it was a bare `wayfinder:generate` — delete it and regenerate with the path.

## Dashboard widgets — `@/components/x/dashboard/`

Reusable, dependency-free (inline-SVG) widgets for building dashboards:

- `XStatCard` — KPI card: `label`, `value`, optional `icon`, `description`, and `trend` (a percentage; positive renders green/up, negative red/down).
- `XAreaChart` — fluid-width, theme-aware SVG area+line chart from a `{ label, value }[]` series.
- `XChartCard` — a Card wrapping `XAreaChart` with title/description/action/footer.

**Motion:** `XStatCard`/`XChartCard` animate in with a snappy fade-rise (via `motion/react` — the project's animation lib; import `motion`/`useReducedMotion` from `motion/react`, never a bare `framer-motion`). Pass `index={0,1,2,…}` in a grid so the cards **stagger** in; `XStatCard` also lifts on hover. All of it self-disables under `prefers-reduced-motion` — always guard new motion with `useReducedMotion()` and keep durations short (~0.15–0.25s) to match the existing feel.

Feed them server-computed data (counts, a short time series) from a controller — see `DashboardController` and `resources/js/pages/admin/dashboard/index.tsx`. No charting dependency is installed by design; if you need axes/tooltips/legends, propose adding a chart library first (dependency changes need approval).

## Motion — `motion/react`

Animation is intentionally minimal, purposeful, and snappy. **`motion` is the only animation dependency** — import `motion` / `useReducedMotion` / `AnimatePresence` from `motion/react` (never a bare `framer-motion`). Rules: keep durations short (~0.15–0.25s, `easeOut` or a stiff spring), always give `initial={false}` (or an equivalent guard) under `useReducedMotion()`, and don't re-animate on every state change (animate on mount, not on each keystroke/filter). Overlay chrome (dialogs, sheets, dropdowns, toasts) already animates via `tw-animate-css` `animate-in`/`animate-out` — don't re-wrap it.

Already built in (reuse, don't re-add):

- **`XPage`** — fades/rises the page body on every navigation, so all pages get a snappy entrance for free.
- **`XDataTable`** — crossfades from skeleton to table when the deferred prop resolves (via `XDeferred`); **filter tabs** have a sliding `layoutId` pill.
- **`XDeferred`** (`components/x/x-deferred.tsx`) — the smooth replacement for Inertia's `<Deferred>`: same `data` + `fallback` + children API, but it **crossfades** fallback → content (skeleton fades out, content fades in) instead of a hard cut. Inertia auto-loads deferred props via the router, so `<Deferred>` is only presentational and this is a drop-in swap. **Use `XDeferred`, not `<Deferred>`, for any deferred UI.**
- **Dashboard widgets** — `XStatCard`/`XChartCard` stagger in via an `index` prop (`XStatCard` also hover-lifts).
- **Detail/show pages** — stagger list/timeline items with a small per-item `delay` (see the audit trail in `resources/js/pages/admin/products/show.tsx`).
- **Settings layout** (`resources/js/components/layouts/settings/layout.tsx`) — nav items stagger in with a sliding `layoutId` active-pill, and `{children}` is keyed by `page.component` so each settings page fades in on navigation (the persistent layout itself never remounts). Reuse this pattern for any persistent-layout section.

### Animate a page as a whole, or not at all

A new page or component gets **minimal micro-animation by default** — but the unit of consistency is the PAGE, not the component. Half an animated page reads as broken: a card that fades in beside three that snap into place looks like a bug, not a flourish.

So when adding a page or a section:

- **Every sibling in a group animates the same way.** A grid of cards either all stagger (`index={0,1,2…}`) or none do. Same for list rows, timeline entries, form sections.
- **Stagger within a group; do not animate each item independently.** A shared small per-item `delay` reads as one motion; unrelated durations read as jitter.
- **Inherit rather than re-add.** `XPage` already fades and rises the page body, `XDataTable` crossfades from its skeleton, the settings layout staggers its nav. Another entrance on top double-animates and feels sluggish.
- **Animate the arrival, not the interaction.** Mount, route change, a deferred prop resolving — not every keystroke, filter change or re-render.
- **Keep it under perception.** ~0.15–0.25s. If it is noticeable *as* an animation, it is too slow.

If a page cannot be animated consistently — some parts stream in, others are already there — leave the inconsistent parts static. No animation beats uneven animation.

The Motion MCP server (`motion` in `.mcp.json`, hosted, free tier) searches current Motion docs and examples; prefer it over recalling an API from memory.


The reference implementation to copy is `data-table-action-bar.tsx` (`AnimatePresence` + short `initial`/ `animate`/`exit`).

## Backups — `Settings › Backups` (spatie/laravel-backup)

A permanent, real settings feature — a good example of a non-DataTable admin page (backups are disk files, not Eloquent rows, so it uses a plain shadcn `Table`, not `XDataTable`). Gated by `FoundationEntity::Backups`.

- `app/Http/Controllers/Settings/BackupController.php` — `edit` (schedule form + deferred list/health), `run` (queues `RunBackupJob`), `updateSchedule` (`precognitive`), `download`, `destroy`. Lists via `Spatie\Backup\BackupDestination\BackupDestination`.
- `app/Models/BackupSetting.php` — singleton (`BackupSetting::current()`) holding the UI-managed schedule; `routes/foundation/console.php` reads it to register `backup:run`/`backup:clean`, and `FoundationServiceProvider::configureBackupRetention()` applies the retention (`keep_days`) to cleanup. Config: `config/backup.php`.
- `resources/js/pages/settings/backups.tsx` — `XForm` schedule + health `XStatCard`s + backups table; realtime status via `useUserChannel('BackupStatusUpdated', …)` (see `rules/realtime.md`).

## Non-negotiables

- Project things go in the project's files — see the table at the top.
- Reuse the primitives above; match sibling files for structure/naming (check the Users and Roles modules first).
- Authorize in the controller with `GateHelper`; never scatter raw permission strings such as `Gate::authorize('read.users')`. A record-level `Gate::authorize('view'|'update'|'delete', $model)` is still required on actions that resolve a model (see `.ai/rules/controllers.md`). Put routes in the right panel group (`panel:`), and roles/users management behind `main` — see `rules/panels-and-roles.md`. Built-in roles are code-only; never make them editable via the UI.
- Models exposed in URLs use `HasUuid` — the frontend sends the **uuid** route key, never the raw id.
- Flash user feedback with `Toast`, redirect back to the (panel-prefixed) `*.index` named route after write actions.
- Use Wayfinder route/action functions (`@/generated/*`); do not hardcode paths in React.
- Do not add base dirs or dependencies without approval. Do not create doc files unless asked.
- Use **pnpm** for all Node tooling (`pnpm`, `pnpm dlx`, `pnpm run …`) — never `npm`/`npx`/`yarn`.
- After editing PHP run Pint; after editing TS/JS run Ultracite. Add/adjust a Pest test for the change.
- **Keep this skill in sync.** Whenever you change a reusable component or core feature this skill documents — the `x/` components (props/behavior), the `DataTable` layer, permissions/enums, model traits, helpers, dashboard widgets, the Brevo email pipeline, the realtime layer (`BroadcastableEvent` / `use-realtime`), routing/Wayfinder conventions, or add a new reusable primitive — update the matching guideline in the **same change** so the docs never drift.

## Keeping this skill current

- **Source of truth:** `.ai/skills/project-conventions/` (`SKILL.md` + `rules/*.md`). Edit here.
- **There is no sync step.** `.claude/skills/project-conventions` and `.github/skills/project-conventions` are symlinks to this directory, so a new or edited `rules/*.md` is live the moment it is saved. Confirm with `ls -ld .claude/skills/project-conventions`.
- **Never replace either symlink with a copy.** A real folder there stops tracking this directory and starts drifting the moment one side is edited.
- Keep examples generic (placeholder resource names, no demo references) and code snippets matching the real signatures — if a prop, method, route, or config key changes, change it here too.

## Related skills (activate alongside this one)

`laravel-best-practices`, `inertia-react-development`, `wayfinder-development`, `laravel-query-builder`, `laravel-permission-development`, `testing-best-practices`, `tailwindcss-development`, `spatie-laravel-php`, `spatie-javascript`. This skill documents this project's own primitives; those cover the underlying packages.

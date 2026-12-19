# Foundation capabilities

What this foundation ships, where each thing is documented, and where a change to it gets written down.

`docs/README.md` routes _documents_. This file routes _capabilities_ and _changes_.

## How to read the table

| Column | Means |
| --- | --- |
| Rule file | What an agent loads to **build** with it. `rules/*` are in `.ai/skills/project-conventions/`; `.ai/rules/*` are path-globbed. |
| Foundation doc | What a human reads to understand **how it works and why**. |
| Status | ✅ covered · 📝 partial, needs work · ⏳ nothing yet |

Coverage means the capability is documented, not that the code is unfinished — every capability below is implemented and tested.

## Forms, tables and inputs

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| Form system (`XForm` + Precognition) | `rules/frontend-forms.md` | `architecture/frontend.md` | ✅ | 27 field adapters over `x/components` primitives |
| Datatable (TanStack + Query Builder) | `rules/frontend-tables.md`, `rules/backend-crud.md` | `architecture/backend.md`, `architecture/frontend.md` | ✅ | Server-driven; `app/Support/DataTable` |
| Input widgets (color, date/time, tags, async dropdown, multi-select, OTP, money, phone, rating) | `rules/frontend-forms.md` | — | ✅ | `resources/js/components/x/components/` |
| Rich text editor (Tiptap + HTMLPurifier) | `rules/uploads-and-editor.md`, `.ai/rules/editor.md` | — | ✅ | Image lifecycle shares the upload pipeline; gotchas live in the rule file |
| Async file uploads | `rules/uploads-and-editor.md`, `.ai/rules/uploads.md` | — | ✅ | Staged-token flow end to end; `.ai/rules/uploads.md` keeps the security invariants |
| API upload staging (`upload_token`) | `rules/uploads-and-editor.md`, `.ai/rules/uploads.md` | `api/README.md` | ✅ | `api_uploads` with a morph owner; only types with `'api' => true`; single-use `ApiUploads::promote()` under `FOR UPDATE`; `uploads:prune-api` |
| CSV / XLSX export | `rules/backend-crud.md` | — | ✅ | Streams via `cursor()`; `throttle:exports` and `CsvWriter::cell()` formula-escaping are the two easy things to miss |
| Queued, audited table exports | `rules/backend-crud.md` | — | ✅ | `QueuedExport` + `TableExport`; owner-only download while ready and unexpired; `config/exports.php`; `model:prune` removes files |

## Authorization and identity

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| RBAC (enum-driven permissions) | `rules/panels-and-roles.md` | `architecture/backend.md` | ✅ | Entity/Role/Panel contracts + `GateHelper` |
| Roles, sub-users, delegation | `rules/panels-and-roles.md` | `architecture/backend.md` | ✅ | De-escalation: a sub-role holds a subset of its creator's delegatable permissions |
| Editable built-in roles | `rules/panels-and-roles.md` | — | ✅ | `HasEditablePermissions`: the super-admin edits a declared part, the seeder keeps it |
| Panels and multi-panel routing | `rules/panels-and-roles.md` | `architecture/backend.md` | ✅ | `routes/panels/*`, `EnsurePanelAccess` |
| Impersonation | `rules/panels-and-roles.md` | — | ✅ | Audit-aware via `ImpersonationAwareUserResolver` |
| Auth flows (login, reset, step-up, session eviction) | `rules/auth-and-settings.md` | — | ✅ | No Fortify, so events and throttling are hand-wired; three separate session mechanisms |

## Notifications

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| Push (FCM) | `rules/push-and-pwa.md` | — | ✅ | `app/Support/Fcm/` is the only code touching Firebase |
| Campaigns (multi-channel) | `rules/notifications.md` | — | ✅ | Per-channel delivery rows; adding a channel needs no schema change |
| In-app inbox | `rules/notifications.md` | — | ✅ | Self-scoped JSON; the bell polls rather than re-rendering |
| Notification bell filter, history and sound | `rules/notifications.md` | — | ✅ | Per-category unread counts and mark-read, a paginated history page, a synthesized chime muted per browser |
| Preferences + signed unsubscribe | `rules/notifications.md` | — | ✅ | Missing row means subscribed; `Security` is not opt-outable |
| Customer consent and topics | `rules/notifications.md`, `.ai/rules/api.md` | `api/README.md` | ✅ | Marketing is opt-in for customers; devices join `customer.{category}` topics only with consent; run `customers:resync-topics` after enabling push |
| SMS transport (`log`, `fake`, `none`, project drivers) | `rules/notifications.md` | — | ✅ | `config/project/integrations.php` adds a driver; production refuses `log` and `fake` by resolved class |
| CAPTCHA (`turnstile`, `fake`, `none`, project drivers) | `rules/auth-and-settings.md` | — | ✅ | After 3 failed sign-ins; `config/project/integrations.php` adds a driver; production refuses `fake` by resolved class; CSP origin only for `turnstile` |
| One-time codes (email/SMS, hashed, capped) | `rules/auth-and-settings.md` | — | ✅ | `OtpService`; purposes via `OtpPurpose`; fixed test code refused in production; `otp:unlock`, `otp:prune` |
| Login method per panel (`password`, `email_code`, `password_and_email_code`) and guest redirect | `rules/auth-and-settings.md` | — | ✅ | `Panel::loginMethod()` and `loginRoute()`; code-only users answer like an unknown email on the password and reset forms; `/login/code`, `/sign-in-code` |
| Branded mail (one layout, brand config, RTL, preview page) | `rules/backend-crud.md` | — | ✅ | `resources/views/vendor/mail`; `config('mail.brand')`; `Brand`; `/dev/mail-previews` outside production |
| Brevo mail transport | `rules/backend-crud.md` | — | ✅ | Already documented; provider reference corrected to `FoundationServiceProvider` |

## Platform

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| Realtime (Reverb + Echo) | `rules/realtime.md` | — | ✅ | `BroadcastableEvent`, per-user and per-entity channels |
| PWA | `rules/push-and-pwa.md` | — | ✅ | One service worker for push and caching; iOS needs an installed app for Push API |
| WebMCP (browser agent tools) | `rules/webmcp.md` | — | ✅ | Off unless `VITE_WEBMCP_ENABLED=true`; tools gated by CASL; writes open forms, never submit |
| API layer (Sanctum) | `.ai/rules/api.md` | — | ✅ | Already complete; glob widened so the rule fires on `routes/foundation/api.php` where the endpoints live |
| Coded API errors | `.ai/rules/api.md` | `api/README.md` | ✅ | Every `api/*` error carries `code`, `meta` and `request_id`; codes come from `FoundationApiError` plus a project enum; strings in `lang/*/api.php` |
| Customer (mobile) API | `.ai/rules/api.md` | `api/README.md` | ✅ | Separate `customers` identity; `EnsureCustomer` and `EnsureNotCustomer` keep the two token populations apart; committed OpenAPI file; the `mobile-demo` module is deleted by `foundation:init` |
| App shell (sidebar, breadcrumbs, ⌘K, toasts) | `rules/app-shell.md`, `.ai/rules/config.md` | `architecture/frontend.md` | ✅ | Palette and sidebar share one permission-filtered list |
| RTL and UI translations | `rules/i18n-and-rtl.md`, `.ai/rules/js.md` | — | ✅ | Direction from locale, logical classes enforced by arch test, `useT()`, mobile locales default `en,ar` |
| Dashboard widgets + motion | `SKILL.md` section | — | ✅ | Dependency-free charts; animate a page as a whole, never half of it |
| Error pages | `rules/app-shell.md` | — | ✅ | Three mechanisms; styled pages deliberately skipped in local/testing |
| Theming / dark mode | `rules/auth-and-settings.md` | — | ✅ | Cookie must stay unencrypted or the theme flashes |
| Model traits | `rules/backend-crud.md` | — | ✅ | All five listed; `BroadcastsToEntity` detailed in `rules/realtime.md` |

## Operations

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| Audit trail | `rules/audit-and-privacy.md` | — | ✅ | Three security events are not attribute changes and need `SecurityAudit::record()` |
| Privacy / DPDP | `rules/audit-and-privacy.md`, `.ai/rules/privacy.md` | `privacy.md` | ✅ | Erasure tier is the asymmetric call; erase/export work while dormant |
| Backups | `SKILL.md` section | — | ✅ | Non-DataTable admin page worth copying; cadence is a DB row, not config |
| Scheduled commands and retention | `rules/scheduling-and-ops.md` | — | ✅ | Hygiene always on; retention dormant until `privacy.enabled` |
| Security hardening | `rules/security.md` | — | ✅ | CSP is enforced by default and fails silently in the browser; middleware order is load-bearing |
| Observability | `rules/scheduling-and-ops.md` | — | ✅ | Telescope is filtered outside local and gated to the oldest user |
| Deploy scripts and server files | — | `deployment.md` | ✅ | `deploy/deploy.sh` release-directory deploy, templated systemd units, nginx and php-fpm examples, optional Cloudflare real-IP refresh; never run against a server by CI |
| Deployment | — | `deployment.md` | ✅ | Debian 13 |

## Tooling

| Capability | Rule file | Foundation doc | Status | Notes |
| --- | --- | --- | --- | --- |
| Starting a project | — | `starting.md`, `decisions/0002-copy-once-starter.md` | ✅ | `foundation:init` copies the starter once and deletes itself |
| Shared agent instructions | — | `_agents-shared.md` | ✅ | Inlined at the top of `AGENTS.md`, because only Claude Code expands `@` imports; `CLAUDE.md` is only `@AGENTS.md`. `agents:verify --fix` rewrites the block from the source, restores the pointer and rebuilds the skill mirrors |
| Pre-merge review | `.ai/skills/project-review/` | — | ✅ | Ask-only for Claude (`disable-model-invocation`) and Codex (`agents/openai.yaml`); mirrored into all three trees |
| Testing (Pest + Vitest) | `.ai/rules/tests.md`, `.ai/rules/form-tests.md` | — | ✅ | Real MySQL, `demo` group isolation, MSW; `pest --agent` for one-off probes |
| Browser / E2E tests | `rules/browser-testing.md` | — | ✅ | Real Chromium; `browser` group, **local gate only**; uses `DatabaseTruncation`, not `RefreshDatabase` |
| Code quality | `.ai/rules/general.md`, `.ai/rules/js.md` | — | ✅ | Configs are the source of truth; never quote a rule or threshold in prose |
| Codegen (Wayfinder, permissions) | `SKILL.md` note, `.ai/rules/js.md` | — | ✅ | A bare `wayfinder:generate` writes where nothing imports from; pass `--path` or use Vite |
| Demo resource (Products, Staff) | `SKILL.md` | `../README.md` | ✅ | Deleted by `foundation:init`. Copy it, never depend on it |

---

# Where a change gets written down

Pick the row that matches what you did. Most changes are the first row.

| What happened | Where it goes |
| --- | --- |
| Routine fix or feature, **in the template** | root `CHANGELOG.md`. Add a **Porting notes** block if a project has to do anything by hand |
| Routine fix or feature, **in a project** | `docs/project/CHANGELOG.md` |
| A non-obvious bug you would hit again | the capability's `## Known gotchas` — in its foundation doc, or in its rule file if it has no doc |
| An architecture or technical call, **template-wide** | a new ADR in `docs/foundation/decisions/` |
| An architecture or technical call, **project-specific** | a new ADR in `docs/project/decisions/` |
| The client changed scope after baseline | a dated entry in the relevant `docs/project/requirements/*.md`. Leave `SRS.md` alone — it is the baseline |
| A breaking or additive API change | `docs/project/api/changelog.md` |
| A durable convention worth enforcing | `.ai/rules/`, via the Boost `record-rule` tool — not a markdown file you invent |

One rule overrides the table:

- **Don't write a document nobody asked for.** A note that fits in a reply belongs in the reply. `.ai/rules/docs.md` has the full policy.

## Adding a capability

New capability in the starter? Add a row above, a rule file under `.ai/skills/project-conventions/rules/`, and a line in that skill's `SKILL.md` index. In the template, then `php artisan test --compact tests/Feature/Template` — every project-owned file needs a stub.

# Scheduling, retention and observability

Everything scheduled lives in **`routes/foundation/console.php`**, which `routes/console.php` (the project's, and where your own schedules go) requires. `php artisan schedule:list` is the authoritative answer to what actually runs.

## What the schedule is for

Two different jobs, deliberately separated:

| Kind | Examples | Always on? |
| --- | --- | --- |
| **Hygiene** — bounds table growth | `telescope:prune`, `audits:prune`, `queue:prune-failed`, `queue:prune-batches`, `tokens:prune`, `otp:prune`, `auth:clear-resets`, `app:prune-temporary-files`, `push:prune-devices` | yes |
| **Retention** — deletes personal data on a timer | `notifications:prune`, `privacy:prune-exports`, `app:purge-stale-users` | only when `privacy.enabled` |

The split is a policy decision, not a technical one: how long you may keep someone's data is a legal judgement, so the template will not pick a default. Hygiene stays on because it only bounds growth. See `docs/foundation/privacy.md`.

**Identity erasure is never scheduled.** `app:erase-user` is a deliberate, per-person act — a name may be under a retention obligation only a human can judge.

## Adding a schedule

Project schedules go in `routes/console.php`, above the `require`. Rules:

- **Anything that can overlap needs `withoutOverlapping()`.** `push:dispatch-due` runs every minute; two overlapping runs would double-send.
- **Guard anything that reads the database.** `routes/console.php` is loaded on every `artisan` invocation, including before migrations have run — hence the `BackupSetting::isConfigured()` check around the backup block. Without it a fresh install cannot run `artisan` at all.
- **Read, do not create.** That block uses `first()`, not `current()`: `current()` is a `firstOrCreate`, so merely registering the schedule used to write a settings row — and an audit record for it — on every console boot.

In local dev nothing starts the scheduler except `php artisan dev`, which registers `schedule:work` via `FoundationServiceProvider::boot()`. Without it a scheduled campaign sits in `scheduled` forever and looks like a timezone bug rather than a missing process.

## Time zones

Instants stay UTC everywhere, in the database and in API resources. Only the meaning of "a day" depends on a zone:

- **On a request**, use `ViewerTimezone` (the browser's cookie). It falls back to the display zone when the cookie is missing or invalid.
- **Off a request** (queued jobs, mail, SMS day caps, exports), use `DisplayTime`: `zone()`, `now()`, `local()`, `iso()` and `startOfDay()`. It reads `APP_DISPLAY_TIMEZONE` (`app.display_timezone`), which defaults to `app.timezone` and is validated at boot.
- There is no per-user time zone. `DisplayTime::iso()` is for a project that wants local offsets in an API; the template's resources send UTC.

## Long-running jobs

`RunBackupJob` and `SendNotificationCampaignJob` route themselves onto `queue.long_queue`, and `queue.long_connection` when one is set. The invariant, pinned by `tests/Feature/ProductionConfigTest.php`: **the connection's `retry_after` must exceed the longest job timeout.** Below it, the queue releases a job that is still running and a second worker starts it in parallel.

A `null` long connection means the default one, which is what keeps the sync driver in tests and the local database queue behaving normally.

## Observability

| Tool | Where | Use it for |
| --- | --- | --- |
| Telescope | `/telescope`, `config/telescope.php` | what a request, job or command actually did |
| Debugbar | local only, `fruitcake/laravel-debugbar` | queries and timing on a page you are looking at |
| Pail | `php artisan pail` | tailing logs |
| Boost | `.mcp.json` | agent-facing DB, docs and log tools |

Telescope is **filtered in non-local environments** — only reportable exceptions, failed requests, failed jobs, scheduled tasks and explicitly monitored entries are recorded. Everything is recorded locally. If a production trace is missing, that is the filter, not a bug.

Access in non-local environments is gated to the **first (oldest) user by email**. `Telescope::night()` is on, and cookies plus CSRF headers are hidden from recorded entries outside local.

Telescope entries are personal data and are both pruned (`telescope:prune`, daily) and erasable (`App\Support\Privacy\Sources\TelescopeSource`). A new table holding user data needs the same pair — see `.ai/rules/privacy.md`.

## Known gotchas

- **`schedule:list` is the truth.** The backup entries are conditional on a database row, so reading `console.php` alone can tell you the wrong thing.
- **A missing `withoutOverlapping()` on a minutely command is a double-send**, and it only shows up under load.
- **Anything touching the database at schedule-registration time breaks `artisan` on a fresh checkout** — guard it, and never use a `firstOrCreate` accessor there.
- **Retention commands are dormant by default.** If you expect data to be disappearing and it is not, check `privacy.enabled` before debugging the command.
- **Moving a long job off the long connection is a double-delivery bug**, not a performance tweak.
- **Telescope shows nothing in production for an ordinary request.** That is the filter doing its job; do not widen it to debug one issue and leave it widened.

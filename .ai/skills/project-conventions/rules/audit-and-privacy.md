# Audit trail and personal data

Two systems that answer different questions about the same rows: the audit trail says **who did what**, and the privacy module says **what we still hold about a person**. They meet at erasure, where the trail is de-personalised rather than deleted.

`.ai/rules/privacy.md` is the dormancy contract and is authoritative on what `privacy.enabled` does and does not gate — read it before touching the module. This file is how to build against both.

## Audit trail

Every model that matters implements `AuditableContract` and uses `Auditable` (owen-it/laravel-auditing), which records attribute changes. Reach it with `$model->audits()` and `$audit->getModified()`; the show-page pattern is in `rules/frontend-tables.md`.

**Three security events are not attribute changes**, so they would be invisible:

| Event | Why Eloquent misses it |
| --- | --- |
| role / permission grants | pivot writes on `model_has_roles`, `role_has_permissions` — no model events |
| impersonation start/stop | session state |
| login, logout, failed attempt, lockout, password reset | authentication, not persistence |

`SecurityAudit::record()` writes those as first-class audit rows, tagged `security`. The listeners are `LogPrivilegeChange`, `LogImpersonation` and `LogAuthenticationEvent`, **bound explicitly** in `FoundationServiceProvider::configureSecurityAuditing()`.

**Event discovery is off** (`->withEvents(discover: false)` in `bootstrap/app.php`). Laravel would otherwise also scan `app/Listeners` and bind every one a second time, writing each security audit twice. If you add a listener there, register it explicitly too — do not turn discovery back on.

Two resolvers are swapped in `config/audit.php`:

- `ApiAwareUserResolver` — wraps `ImpersonationAwareUserResolver`, where the _impersonator_ is recorded as the actor with an `impersonating:{id}` tag, so the trail never credits an action to the person whose account was borrowed. With no session actor, a Sanctum token holder is the actor, but only a `User` or a `Customer`; any other token model stays unnamed.
- `CommandSafeUrlResolver` — in console context records the command **name** only. Arguments are dropped because they routinely contain an email or a user id.

`audits:prune` (daily, `config/audit.php` → `retention`) is the only thing that bounds the table, and it is hygiene rather than retention — see `rules/scheduling-and-ops.md`.

## Making a model a personal-data source

A model with a `user_id` opts in with two contracts and a trait:

```php
final class ExampleLog extends Model implements ErasesPersonalData, ExportsPersonalData
{
    use HasPersonalData;

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Operational;   // the default; override only to differ
    }
}
```

Then register it in **`config/project/privacy.php`** (appended to `privacy.sources`; `config/privacy.php` stays as shipped).

`HasPersonalData` gives you export, count and erase for free. Note that erasure uses `forceDelete()` on a soft-deleting model — a trashed row still holds the data you were asked to remove.

### Choosing the tier

| Tier | Holds | Removed |
| --- | --- | --- |
| `Operational` | telemetry, sessions, device fingerprints, notification bodies | on a timer once the user is deleted |
| `Identity` | names, addresses, anything identifying | only when a person decides retention has expired |

Get this wrong in the `Operational` direction and you destroy something that was under a retention obligation. `UserNotificationPreference` is the worked example of why it matters: a missing row means _subscribed_, so purging preferences on the operational clock would silently flip a withdrawn consent back to opted-in and destroy the `opted_out_at` proof of when it was withdrawn.

## Erasure and export

`app:erase-user` and `app:export-user` **work while the module is dormant**. The duty to answer an access request does not wait for a config flag. Never add a `config('privacy.enabled')` check to the eraser, exporter, scrubber or registry.

Identity erasure is never scheduled — only `app:erase-user`, run deliberately.

The audit trail is **scrubbed, not deleted**: names, emails, IPs and user agents come out, the sequence of events stays, and `user_id` is deliberately kept so "the same actor did these five things" is still answerable anonymously. The scrubber recovers **every** name and address the person ever had from the rename history in the trail itself — scrubbing only the current pair left the old one plainly readable after a reported-successful erasure.

## Refusing an erasure

A source that must keep a person while a duty is open (an unpaid invoice, an unsettled booking) implements `App\Contracts\RefusesErasure` next to its erasure contract and returns an `ErasureRefusal(code, message)`, or null to allow. Staff sources are listed in `privacy.sources`, customer sources in `mobile.erasers`. Both erasers ask every source before any `purgeExternalState`, and in `--dry-run`; the commands print `Refused [code]: message` and exit with failure. `DELETE /customer/me` answers 409 `deletion_blocked` with `meta.reasons: [{code, message}]` and changes nothing. The operational prune (`app:purge-stale-users`) is not vetoed.

## Scrubbing project identifiers

Add `phone`, `national_id` and the like to `config/project/privacy.php` `scrub.keys`: their value is replaced by `[erased]` on the erased person's own audit rows. `scrub.name_keys` and `scrub.email_keys` extend the keys matched against the person's names and addresses; `*_suffix` matches a key ending in `_suffix`.

## Known gotchas

- **A new table with a `user_id` is a new personal-data source.** Add the contracts, the trait and the `config/project/privacy.php` entry in the same change, or `RegistryCompletenessTest` fails once the module is enabled.
- **Do not re-enable event discovery.** It double-binds every listener and writes every security audit twice.
- **A new security-relevant action that is not an attribute change needs an explicit `SecurityAudit::record()`.** Nothing will tell you it is missing.
- **`config('privacy.enabled')` in a test changes nothing on its own** — the schedule is registered at boot, so `refreshApplication()` with the env var set is required. See `RetentionScheduleTest`.
- **Enforcement tests use `skipUnlessPrivacyEnforced()`; machinery tests must run either way.** A machinery test behind that helper stops covering anything in a dormant project.
- **`Operational` is the trait default.** Anything identifying has to say so explicitly, and the cost of the wrong answer is asymmetric.

# The privacy module

Ships complete and **switched off**. The machinery is here — erasure, access requests, audit scrubbing, a personal-data registry, a Privacy page — but no retention policy runs until someone decides this project is subject to one.

That decision has legal weight and only the project owner can make it, so the foundation does not make it for them. What a template _can_ get wrong is deleting real data on a schedule nobody chose.

## Legal frame

The code names no country: the regulator, the contact's title, the retention floor and its citation are config (`privacy.notice.regulator`, `privacy.notice.contact.designation`, `privacy.minimum_retention`), set in `config/project/privacy.php`. The compliance templates in `docs/project/compliance/` cite Indian law as a worked example, so for another jurisdiction rewrite them. For India:

- **DPDP Act 2023 and DPDP Rules 2025.** Most duties apply from 13 May 2027.
- **IT Act 2000 s.43A and the SPDI Rules 2011.** They apply until that date.
- **CERT-In Directions (2022).** They apply now.

Staff data is processed as a legitimate use for employment (s.7(i)), so the app needs no consent screen. It sets only essential cookies, so it needs no cookie banner either. Both change if you add public sign-up, analytics or marketing trackers, or children's data.

Two defaults follow from the law, and both apply whether or not the module is on:

- `AUDIT_RETENTION_DAYS` and `PRIVACY_OPERATIONAL_RETENTION_DAYS` default to 365, and `privacy:check` warns, and never fails, when a window in `privacy.minimum_retention.keys` is below `privacy.minimum_retention.days`. In India, DPDP Rules 6(1)(e) and 8(3) are the citation: set `minimum_retention.citation` to name them, since the warning quotes none by default.
- **Settings › Privacy** publishes the privacy contact to every signed-in user once `PRIVACY_CONTACT_EMAIL` is set. In India, Rules 9 and 14 and SPDI Rule 5(9) require it: set `regulator` to the Data Protection Board of India, `designation` to "Grievance Officer", and `extra_rights` to `[['Nomination', 'someone to act for you in case of death or incapacity.']]`.

## What "off" actually means

`config/privacy.php` → `enabled`, from `PRIVACY_ENABLED`. It gates three things and nothing else:

| Off | On |
| --- | --- |
| `notifications:prune`, `privacy:prune-exports` and `app:purge-stale-users` are not scheduled | all three run nightly |
| `privacy:check` reports findings as warnings and exits 0 | findings fail the build and the deploy |
| the registry-completeness test skips in a project | a new table with a `user_id` must be registered or the suite fails |

Everything else works either way, deliberately. `app:erase-user` and `app:export-user` answer a request by hand on day one — a dormant module still has to be able to honour one, because the obligation does not wait for a config flag.

The always-on prunes (`audits:prune`, `auth:clear-resets`, `tokens:prune`, `telescope:prune`, `queue:prune-*`, `app:prune-temporary-files`, `push:prune-devices`) stay scheduled regardless. They bound table growth rather than enforce a retention policy.

## Turning it on

1. **Register this project's tables.** Anything holding personal data goes in `config/project/privacy.php`, which folds into `privacy.sources` — see `App\Support\ProjectConfig`. Do not edit `config/privacy.php`.

   A source implements `ExportsPersonalData`, `ErasesPersonalData`, or both. For a model with a `user_id`, the `HasPersonalData` trait is usually enough.

2. **Decide the retention windows.** `PRIVACY_OPERATIONAL_RETENTION_DAYS`, `NOTIFICATION_RETENTION_DAYS`, `PRIVACY_EXPORT_RETENTION_DAYS`, `AUDIT_RETENTION_DAYS`. `0` disables that prune. These are the numbers you will have to defend, so they belong to a person, not to this file.

3. **Adapt the five templates in `docs/project/compliance/`:** the processing register, employee privacy notice, monitoring disclosure, retention schedule and breach response. They are accurate about what this codebase does and deliberately leave the legal conclusions open. `retention-schedule.md` maps each table to its trigger, window and command, and has to stay in step with `config/privacy.php`.

4. **Publish the contact.** Set `PRIVACY_CONTACT_EMAIL` and the other `PRIVACY_CONTACT_*` values, and `PRIVACY_NOTICE_URL` if the full notice lives elsewhere. This does not depend on the flag. Do it even while the module is dormant.

5. **Set the flag**, then confirm both halves took effect:

   ```bash
   php artisan schedule:list | grep -E 'notifications:prune|prune-exports|purge-stale-users'   # expect 3
   php artisan privacy:check                                                                   # now fails on a real hazard
   php artisan test --compact tests/Feature/Privacy
   ```

   Step 5 is where the registry-completeness test starts applying. If it fails, it has found a table nothing would erase — which is the point. Register it, or add it to that test's exemption list with a reason.

## Answering a request while dormant

```bash
php artisan app:export-user <id> --path=storage/app/exports/access-request.json
php artisan app:erase-user <id> --dry-run    # counts only, changes nothing
php artisan app:erase-user <id>
```

Erasure refuses a super-admin, is idempotent via `users.erased_at`, and records a counts-only receipt in the security audit trail. It never records what it erased.

## Refusing an erasure

A source implementing `RefusesErasure` can stop an erasure, for example while the person has an open booking or unpaid invoice. It is asked before anything is purged and in `--dry-run`, so a refusal leaves the person untouched:

```bash
php artisan app:erase-user <id> --dry-run   # prints "Refused [code]: message", exits non-zero
php artisan customers:erase <uuid>
```

A customer asking through the app (`DELETE /customer/me`) gets 409 `deletion_blocked` with `meta.reasons`, and stays active and signed in. The operational prune is not vetoed, so a refusing source must be Identity tier; `PersonalDataRegistry::validate()` rejects one that is not.

## Scrub keys

`config/privacy.php` `scrub` lists which audit keys are rewritten when someone is erased. A project adds identifiers (`phone`, `national_id`) to `scrub.keys` in `config/project/privacy.php`; their value is redacted on that person's own audit rows and on nobody else's.

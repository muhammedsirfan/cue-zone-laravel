# Retention schedule

What each category of personal data is kept for, what triggers its removal, and which mechanism does the removing. **This table and the code are meant to match** — if you change a window here, change the config value beside it, and vice versa.

Every window below is enforced by a scheduled command. `php artisan schedule:list` is the authoritative list of what actually runs.

## Legal minimums

A window below these limits breaks the law, even though the code allows it. `privacy:check` warns when an audit or operational window is shorter than one year.

| Source | Requirement | In force |
| --- | --- | --- |
| DPDP Rules 6(1)(e) and 8(3) | Keep personal data, traffic data and processing logs for **at least one year**, then erase them unless another law requires more | 13 May 2027 |
| CERT-In Directions, 28 April 2022 | Keep ICT system logs for a rolling **180 days, stored in India** | Now |
| DPDP Act s.8(7) | Erase data when the purpose is served, **unless retention is necessary for compliance with any law** (employment, tax, payroll, sector regulators) | 13 May 2027 |

DPDP Rule 8(1)–(2) and the Third Schedule (erase after 3 years of inactivity, with 48 hours' notice) apply only to large e-commerce, online-gaming and social-media platforms. They do not apply to an internal staff system.

## Operational data

Telemetry and session state. It has no value as an employment record. It is also the monitoring data, so it goes on the shortest schedule the law allows: one year (see _Legal minimums_).

| Category | Table | Trigger | Window | Mechanism |
| --- | --- | --- | --- | --- |
| Sessions | `sessions` | user soft-deleted | 365 days (`PRIVACY_OPERATIONAL_RETENTION_DAYS`) | `app:purge-stale-users` |
| Device registry — IP, model, OS, browser, locale, timezone | `user_devices` | user soft-deleted | 365 days | `app:purge-stale-users` |
| API tokens | `personal_access_tokens` | user soft-deleted | 365 days | `app:purge-stale-users` |
| Staged uploads | `temporary_files` + disk | never promoted | 24 hours (`UPLOAD_PRUNE_AFTER_HOURS`) | `app:prune-temporary-files` |
| In-app notifications | `notifications` | age | 180 days (`NOTIFICATION_RETENTION_DAYS`) | `notifications:prune` |
| Stale push tokens | `user_devices` | token undeliverable | 60 days (`PUSH_STALE_TOKEN_DAYS`) | `push:prune-devices` |
| Expired API tokens | `personal_access_tokens` | past idle, cap or staff lifetime | `TOKEN_IDLE_DAYS` (90) unused / `TOKEN_MAX_DAYS` (365) / `STAFF_TOKEN_MINUTES` + 1 day | `tokens:prune` |
| Password reset tokens | `password_reset_tokens` | age | hourly | `auth:clear-resets` |
| Failed jobs | `failed_jobs` | age | 7 days | `queue:prune-failed` |
| Queued job batches | `job_batches` | age | framework default | `queue:prune-batches` |
| Request profiling | `telescope_entries` | age | 48 hours (`TELESCOPE_PRUNE_HOURS`) | `telescope:prune` |
| Access-request exports | `storage/app/exports` | age | 7 days (`PRIVACY_EXPORT_RETENTION_DAYS`) | `privacy:prune-exports` |

**The trigger is deletion, not deactivation.** Disabling an account is reversible and routine — leave, suspension, seasonal staff — so purging on it would destroy the device registry of someone returning next week.

## Identity data

| Category | Table | Trigger | Window | Mechanism |
| --- | --- | --- | --- | --- |
| Name, email address, password hash | `users` | a person decides retention has expired | **not automated** | `app:erase-user` |
| Files that are _about_ the person (`privacy.personal_upload_types`, default `avatar`) | `stored_uploads` + disk | same | **not automated** | `app:erase-user` |
| Campaign targeting — recipient uuids, a saved search term | `notification_campaigns.filters` | same | **not automated** | `app:erase-user` |
| Opt-out records, including when a category was switched off | `user_notification_preferences` | same | **not automated** | `app:erase-user` |
| Delivery failure text quoting an address | `campaign_channel_deliveries.failure_reason` | same | **not automated** | `app:erase-user` |

**Uploads are deliberately identity-tier.** Everything the person uploaded that is _not_ in `personal_upload_types` — product images, editor images, attachments — is a business asset they merely happened to upload. On erasure the row's `user_id` is cleared and **the file is kept**, because deleting it would break a record that has nothing to do with them. That list is an allowlist on purpose: forgetting to add a type keeps a file that could have gone, which is recoverable, where a denylist would destroy a business record, which is not.

**Deliberately not on a timer.** Employment, tax and payroll obligations routinely require keeping a former employee's record for years, and no scheduler can judge whether that period has passed. Run `app:erase-user --dry-run` first; it reports what would go and writes nothing.

The `users` row survives erasure in anonymised form. It is referenced by the audit trail and by `notification_campaigns.created_by`, so deleting it outright would break referential integrity and orphan the security trail.

## Audit trail

| Category | Trigger | Window | Mechanism |
| --- | --- | --- | --- |
| Routine model changes | age | 365 days (`AUDIT_RETENTION_DAYS`) | `audits:prune` |
| Security events — logins, privilege grants, impersonation | age | 365 days (`AUDIT_RETENTION_SECURITY_DAYS`) | `audits:prune` |

An erased user's rows are **not** put on a shorter clock, because after the scrub below they no longer identify anyone — they run out the normal window like any other row.

Audit rows are **scrubbed, not deleted**, when a user is erased: IP, user agent and the query string come out, and the name and address are replaced inside the stored value diffs. The causer link is kept, so "the same actor did these five things" stays answerable without saying who the actor was.

Failed logins against an address with **no** account store a keyed hash and the domain rather than the address, so those rows are not personal data about a non-user in the first place.

## Backups

Backups cover **the whole application directory, not just the database** (`config/backup.php` `include` is `base_path()`). So an archive contains the database dump, every private upload under `storage/app/private`, and the contents of `storage/logs` — which, if `MAIL_MAILER` is `log`, means every email body and recipient address.

Excluded: `vendor`, `node_modules`, `storage/framework`, `storage/app/exports` (access-request responses) and service-account credentials, including `storage/app/firebase`. Note that a glob does not cross `/`, so a credential in a directory the exclude list does not name will be picked up — check before adding a new one.

They carry their own clock: up to **2 years** for yearly backups. An erasure does not reach into an existing backup — if you restore one, re-run `app:erase-user` for anyone erased since it was taken.

## Checking it

`php artisan privacy:check` audits the running configuration for data-protection hazards — the log mailer in production, debug mode, an insecure session cookie, the published example `APP_KEY`, unencrypted backups, a public default upload disk, and a misconfigured personal-data registry. It exits non-zero on a failure, so run it in CI and at the end of a deploy. It is a check rather than a boot-time refusal deliberately: refusing to boot turns a privacy problem into an outage.

**Set `BACKUP_ARCHIVE_PASSWORD`.** It is empty by default, which means the archive is unencrypted, and it holds the entire dataset. Consider an off-host destination too: the default disk is `local`, i.e. the same server the data is already on.

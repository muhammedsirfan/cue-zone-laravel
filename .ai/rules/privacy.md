---
paths:
  - "{config/privacy.php,app/Support/Privacy/**,app/Console/Commands/{PrivacyCheck,EraseUser,EraseCustomer,ExportUser,PruneDataExports,PruneNotifications,PurgeStaleUsers}.php,tests/Feature/Privacy/**}"
  - "app/Contracts/{ErasesPersonalData,ExportsPersonalData,PersonalDataSubject,PurgesExternalState,RefusesErasure}.php"
  - "app/Enums/ErasureTier.php"
  - "app/Traits/HasPersonalData.php"
  - "app/Policies/StoredUploadPolicy.php"
  - "resources/js/pages/settings/privacy.tsx"
---

# Privacy

## The privacy module is dormant by default

`config('privacy.enabled')` is false unless a project sets `PRIVACY_ENABLED=true`. Retention is a legal judgement the project owner makes, so the foundation ships the machinery and not the policy.

The flag gates exactly three things:

- the three retention schedules in `routes/foundation/console.php` (`notifications:prune`, `privacy:prune-exports`, `app:purge-stale-users`)
- whether `privacy:check` fails the build or only warns
- `RegistryCompletenessTest`, via `skipUnlessPrivacyEnforced()`

Nothing else. `app:erase-user` and `app:export-user` must keep working while dormant — the duty to answer an access request does not wait for a config flag. The same holds for the Privacy page (`privacy.show`): it is gated on its contact details, never on `privacy.enabled`. Do not add a new `config('privacy.enabled')` check to the eraser, exporter, scrubber or registry.

Enforcement tests call `skipUnlessPrivacyEnforced()` (which falls back to `onlyInTemplate()`, so the template still checks itself). Machinery tests must run either way.

The schedule is registered at boot, so a test that needs the enabled state must `refreshApplication()` with the env var set — `config()` alone changes nothing. See `RetentionScheduleTest`.

Enablement checklist: `docs/foundation/privacy.md`.

## A source can veto an erasure, and must be asked first

A source that implements `RefusesErasure` (`erasureRefusal(Model $subject): ?ErasureRefusal`) says no with a stable `code` and a `message`. `UserEraser` (identity tier, not the operational prune) and `CustomerEraser` ask every such source after the already-erased check and before any `purgeExternalState`, in a dry run too, so a refusal never leaves a half-erased subject. A refusal comes back on the `ErasureReport` (`isRefused()`), and `app:erase-user` and `customers:erase` print it and exit with failure. A refusing staff source must be `ErasureTier::Identity`, because the operational prune never asks (`PersonalDataRegistry::validate()` throws otherwise). Staff sources are asked from `privacy.sources`; customer sources from `mobile.erasers`.

`DELETE /customer/me` asks `CustomerEraser::refusals()` before it disables the account and answers 409 `deletion_blocked` with `meta.reasons: [{code, message}]`: the account stays active, its tokens are kept and no request row is queued. Do not move that check after the transaction.

## Audit scrub keys are config

`privacy.scrub` decides which audit keys the scrubber rewrites, on rows about the erased person only: `name_keys` and `email_keys` (value replaced when it equals an identity the person had) and `keys` (value always replaced by `[erased]`, for `phone` or `national_id`). An entry is an exact key or `*_suffix` (nothing else, so `*` and `*name` match nothing); a `keys` match redacts an array value whole. A project appends through `config/project/privacy.php` `scrub`; never edit `AuditScrubber` to add a key.

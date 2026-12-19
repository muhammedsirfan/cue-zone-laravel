---
paths:
  - "app/Models/**"
---

# Models

## Keep secrets out of the audit trail

`$hidden` does NOT apply to owen-it/laravel-auditing unless `audit.strict` is on. Both layers are enabled: `audit.strict => true`, a global `audit.exclude`, and `$auditExclude` on `User`.

A model-level `$auditExclude` REPLACES the global list rather than merging with it — so any new auditable model with a password/token/secret column must repeat those keys in its own `$auditExclude`.

The audits table is kept for up to a year and is readable from the admin audit log, so anything landing there is long-lived and widely visible.

---
paths:
  - "database/migrations/**"
---

# Migrations

## Migrations are edited in place, and four are renamed vendor files

Until the first production deploy, schema changes are edited directly into the existing `Schema::create` migrations and applied with `migrate:fresh`. Do not add ALTER migrations.

Files are hand-numbered `0001_01_01_0000NN` in dependency/grouping order (framework auth core -> vendor -> app infra), then real timestamps for feature tables. `0001_01_00_000000_create_vendors_table` sorts first because `users.vendor_id` points at it.

Trap: `0001_01_01_000003_create_permission_tables`, `..._000004_create_audits_table`, `..._000005_create_telescope_entries_table` and `..._000006_create_personal_access_tokens_table` are VENDOR migrations renamed into that block. Laravel's migration ledger keys on filename, so running `vendor:publish` for spatie/permission, owen-it/laravel-auditing, telescope or laravel/sanctum drops a second copy under the vendor's own timestamp and `migrate` then fails trying to create tables that already exist. If you must re-publish, delete the duplicate.

The project is MySQL-only (no sqlite connection), so MySQL-specific column options are fair game — the route-key `uuid` columns are deliberately `char(36)` with `charset('ascii')` (36-byte index entries instead of utf8mb4's 144). A vendor-owned table has a `vendor_id` foreign key and its model uses `BelongsToVendor` (see `database.md`).

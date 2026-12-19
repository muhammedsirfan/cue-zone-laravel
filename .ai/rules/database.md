---
paths:
  - "database/**"
---

# Database

## QUE ZONE runs on MySQL; vendors are kept apart in the application

MySQL is the only engine, so there is no database-level row security: vendor separation (SRS FR-SEC-1) lives in the model layer and its tests.
- Every vendor-owned table has a `vendor_id` and its model uses `App\Traits\BelongsToVendor`. The scope reads as empty when no vendor is set, and refuses to create or move a row into another vendor.
- Raw `DB::table()` / `DB::select()` skip that scope. On a vendor-owned table, query through the model; if raw SQL is unavoidable, filter on `vendor_id` explicitly and cover it with a separation test.
- Code that must read across vendors wraps it in `VendorContext::asPlatform()`; acting for one vendor outside a request uses `VendorContext::run($vendor, ...)`. Queue jobs that touch vendor data restore the context the same way.
- A child row must point at a parent of the same vendor: give the parent `unique(['vendor_id', 'id'])` and the child a composite foreign key on `['vendor_id', '<parent>_id']`.
- Raw SQL is MySQL SQL: `JSON_UNQUOTE(JSON_EXTRACT(...))` or Eloquent's `->` path syntax for JSON, `CAST(... AS SIGNED)`, backtick-quoted identifiers.

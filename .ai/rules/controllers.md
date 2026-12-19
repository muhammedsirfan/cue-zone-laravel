---
paths:
  - "app/Http/Controllers/**"
---

# Controllers

## Entity permission checks are panel-blind — authorize the record too

`GateHelper::read|update|delete(Entity)` only answers "may this user touch X at all". It cannot see panels, role levels, or which record is being touched.

Any action that resolves a specific model — `show`, `destroy`, `updateCell`, or anything binding `{user}`/`{role}` by uuid — MUST also call `Gate::authorize('view'|'update'|'delete', $model)`.

`store`/`update` get this free from their form request's `authorize()`. Actions without a form request do not, and that gap previously let any `delete.users` holder hard-delete any account in any panel, including the super-admin.

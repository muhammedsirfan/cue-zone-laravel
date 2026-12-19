---
name: project-review
description: "Reviews a change in this codebase against the foundation's own invariants before it merges: test coverage on new endpoints, validation mirrored between Precognition and the frontend, authorization actually enforced, N+1 queries on index pages, foundation ownership, and the upload/CSP/notification traps that fail silently. Use when the user asks for a review, a pre-merge check, or a second pass over a branch; never while writing the code it would review."
disable-model-invocation: true
license: MIT
---

# Project review

A pre-merge pass over a change in this codebase. **Only run when asked.** Reviewing your own work in the same turn you wrote it finds almost nothing.

Start with the diff (`git diff main...HEAD --stat`), then work the checklist below, skipping sections the change does not touch. Report findings most-severe first, each with a file:line and what would actually go wrong. Say plainly when a section is clean — a review that only lists problems reads as a review that stopped early.

`.ai/skills/project-conventions/` is what the code should conform to; this is what to check. Read the matching `rules/*.md` before judging a section.

## 1. Project seams

- [ ] In the template, `php artisan test --compact tests/Feature/Template` passes: a new project-owned file has a stub and a `starter` entry, a new demo file a `demo` entry.
- [ ] No project-specific name (entity, panel, role, route, upload type) landed in a `Foundation*` file or in `routes/foundation/`.

## 2. Authorization

- [ ] Every controller action calls `GateHelper::{read,create,update,delete}(...)`. A missing call is not a failing test — it is an open endpoint.
- [ ] No raw permission strings (`Gate::authorize('read.users')`): the enum path through `GateHelper` is the only one that stays in sync with `PermissionEnum::all()`. Record-level `Gate::authorize('view'|'update'|'delete', $model)` is required in addition.
- [ ] Routes sit in the right panel group (`panel:`), and user/role management is behind `main`.
- [ ] Privileged writes carry `password.confirm`; reads do not.
- [ ] New permissions were added to `ProjectEntity`, re-seeded, and `php artisan export:permissions` was re-run so the frontend map matches.
- [ ] Frontend gating with `useAbility` **in addition to**, never instead of, the server check.

## 3. Validation

- [ ] Every write endpoint has a Form Request. Inline `$request->validate()` in a controller does not participate in Precognition.
- [ ] The route carries `precognitive` middleware if the form validates as you type.
- [ ] Rules the frontend also enforces (required, max length, accepted types) agree with the server's. A stricter client silently blocks valid input; a looser one produces a round-trip error the user could have been spared.
- [ ] File fields validate with `new OwnedUpload`, not a bare `string`.

## 4. Tests

- [ ] A new or changed endpoint has a Pest feature test covering the happy path and its authorization failure.
- [ ] New frontend behaviour has a Vitest test.
- [ ] Tests use factories and their existing states.
- [ ] Demo-only tests are in the `demo` group, and `php artisan test --exclude-group=demo` still passes.
- [ ] The test would fail if the change were reverted. A test that passes either way is the most common defect in this category — check it, do not assume it.

## 5. Queries

- [ ] Index pages eager-load what the row renders. Any per-row method call that touches a relation is an N+1; `tests/Feature/Panels/UserIndexQueryCountTest.php` is the pattern for pinning one.
- [ ] `DataTable` filters and sorts go through `AllowedFilter`/`AllowedSort`, not raw request input.
- [ ] Export builds its query from the same `dataTable()` call as `index()`, and the route is throttled.

## 6. The silent failures

These break without an error anywhere in the server log. Worth a look whenever the change is near them — see `rules/uploads-and-editor.md`, `rules/security.md` and `rules/notifications.md`.

- [ ] **Uploads:** the `disk:path` reference is stored, not a resolved URL. Edit pages pass `previewUrls`. Replace and delete paths use `deleteIfOwnedBy`. Editor fields call both `promoteImagesInHtml()` and `deleteRemovedPromotedImages()`.
- [ ] **CSP:** a new external origin (CDN, analytics, embed, font host) is declared in `config/project/security.php`. Otherwise the browser blocks it silently.
- [ ] **Notifications:** code reading preferences treats a missing row as subscribed. A new campaign channel is registered in `config/project/campaigns.php`.
- [ ] **Realtime:** a new broadcast goes to the user's own private channel and its authorization is in `routes/channels.php`.

## 7. Finishing

- [ ] `composer run lint` and `pnpm dlx ultracite check` pass. Judge style by those configs, not by opinion — if something is ugly but they pass, it is in scope for a comment, not a blocker.
- [ ] `docs/foundation/README.md`'s routing table was followed: a non-obvious bug is recorded in the relevant `## Known gotchas`, an architecture call in an ADR, shipped work in the right CHANGELOG.
- [ ] A change to a reusable primitive updated the matching `.ai/skills/project-conventions/rules/*.md` in the same commit.
- [ ] A new page animates consistently — every sibling in a group moves the same way, or none do. A half-animated page reads as a bug, not a flourish. See the Motion section of `project-conventions`.

# One repository with an ownership manifest

Date: 2026-09-13

Status: superseded by [0002-copy-once-starter.md](0002-copy-once-starter.md)

## Context

The template was a project you cloned and edited. Deleting the demo was a prose checklist, and from the first commit a project was a fork: no way to receive a fix to the DataTable layer or the form library without porting it by hand. Coupling was concentrated in a handful of files every project had to edit — three enums, the upload config, the seeder, the service provider, the frontend config — which is exactly where a merge would conflict.

## Options

**Versioned packages.** Extract the foundation into Composer and npm packages a slim skeleton depends on. Cleanest upgrades. But `GateHelper` and `BroadcastsToEntity` are typed on the project's own entities, the `x/` library deep-imports shadcn files that live in the app tree by design, the core modules ship Inertia pages that must sit in the app's Vite root, and migrations are edited in place here rather than added to. Weeks of work, fighting the grain of both Laravel and shadcn, paying off only once several projects exist.

**Agent-first scaffolder.** Keep it an app; make the AI layer the product. Fast, but no upgrade path at all — every foundation fix re-applied by hand, forever.

**One repository, git sync, ownership manifest.** Chosen.

## Decision

One repository. A project is created from it by `foundation:init` and takes upgrades by merging a tagged release. `.foundation/manifest.json` records who owns each path; `merge=ours` protects the project's files; a hook keeps agents and people out of foundation files unless the module is claimed.

Where a file could not have a single owner, it was split in two behind a contract rather than given a comment-marked region inside it. Regions were tried on paper and rejected: an agent cannot be relied on to add a case to the right half of a file, a hook cannot check line ranges, and a wrong-region edit surfaces months later as a merge conflict. A path is checkable; a convention is not.

## Consequences

- A project can take a foundation fix with one command, and can still overhaul RBAC or campaigns by claiming the module.
- The foundation repo is itself a project whose "project" is the demo, so the boundary is exercised every time the demo is touched. There is no second code path that only runs downstream.
- No package extraction, ever. If it is ever wanted, the boundary now exists to make it mechanical — but nothing depends on it happening.
- Upgrades cost a merge, not a version bump. Projects that claim many modules drift, which is visible in `foundation:status` rather than silent.

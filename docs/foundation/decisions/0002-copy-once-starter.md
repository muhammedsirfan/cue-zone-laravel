# A starter you copy once

Date: 2026-10-26

Status: supersedes [0001-ownership-model.md](0001-ownership-model.md)

## Context

0001 made this repository an upstream: a manifest said who owned each path, a guard blocked edits to foundation files, and `foundation:sync` merged tagged releases into projects. The two projects built on it, Nautiqa (ADR 0024) and AutoMakthab (ADRs 0003 and 0038), removed all of that by hand within a week. The manifest, the guard and the claim step cost every change a rule to learn and a hook to work around, in exchange for upgrades that never came. Both ended with the same tree.

## Options

**Keep the ownership model.** Cheapest for this repository, and what 0001 chose. Rejected: it makes every project pay for an upgrade path nobody used.

**Remove it only from new projects.** The template keeps the manifest and the guard, and `foundation:init` strips them. Rejected: the template then carries machinery whose only purpose is a sync that no longer exists, and nothing tests the tree a project actually gets.

**Remove it everywhere, keep one init file.** Chosen.

## Decision

The template is a starter you copy once. `stubs/starter.json` lists what `foundation:init` deletes (`demo`), what a project owns from day one (`starter`, each with a blank stub), what keeps its template content (`keep`) and what only the template needs (`template_only`). Init deletes the demo, applies the stubs, rebrands the package, deletes `template_only` last (itself included) and records the template version in `docs/project/README.md`. Fixes reach existing projects by hand, from `docs/foundation/starting.md` and the changelog's porting notes.

The code layer stays as it is: the `Foundation*` and `Project*` names, `routes/foundation/`, `docs/foundation/`, `agents:verify`. They keep a project's own code apart from the code it started with, which is what makes hand-porting a fix tractable. Renaming them would touch hundreds of files for no gain.

The hygiene `foundation:status --check` gave the template moves into `tests/Feature/Template`, and a CI `starter` job runs init and then lint, types, tests and build on the result.

## Consequences

- A project has no manifest, guard, hooks, claim step or `.gitattributes` merge rules, and every file in it is editable.
- A fix in the template does not reach a project by itself. Each release lists in the changelog what a project has to port.
- The template cannot leave a path without a stub, or a glob matching nothing, without a test failing in the template.

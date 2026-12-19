---
paths:
  - "docs/**"
  - "**/*.md"
---

# Where documentation goes

Two trees, split by what they describe. Writing in the wrong one buries a project's own work among the starter's, or ships it to every project the template starts.

| Write | When |
| --- | --- |
| `docs/project/requirements/` | what this project must do, and for whom |
| `docs/project/specs/` | a design for a feature, before building it |
| `docs/project/plans/` | the implementation steps derived from a spec |
| `docs/project/decisions/` | something you worked out that would otherwise be re-litigated |
| `docs/project/SRS.md` | the agreed requirements baseline — **only** before sign-off |
| `docs/project/out-of-scope.md` | something decided against, so nobody proposes it again |
| `docs/project/api/changelog.md` | a breaking or additive change to the public API |
| `docs/project/CHANGELOG.md` | what shipped in this project |
| `docs/foundation/**` | how the starter's code works; edit it when you change that code |

These override any default location a workflow or skill suggests for specs and plans.

Read `docs/project/requirements/` before designing anything, and `docs/foundation/architecture/` before changing how a foundation feature works.

## Don't write documentation nobody asked for

Only create a file here when the user asked, or when a workflow you are following says to. A design that fits in a reply belongs in the reply.

## Recording a rule

Durable conventions go in `.ai/rules` via the Boost `record-rule` tool, not in a markdown file you invent. Rules there are loaded automatically by path; a document is only read if someone remembers it exists.

# Cue Zone — project documentation

Started from the foundation starter at `unknown` on 2026-12-17. That is the point to diff against when porting a later template fix by hand.

Everything here is this project's own.

| Folder | What belongs in it |
| --- | --- |
| `requirements/` | What this project has to do, and for whom. Start from `TEMPLATE.md`. |
| `specs/` | A design per feature, written before implementation. |
| `plans/` | Step-by-step implementation plans derived from a spec. |
| `decisions/` | One file per decision that future-you would otherwise re-litigate. Start from `0000-template.md`. |
| `SRS.md` | The agreed baseline: numbered functional and non-functional requirements. Frozen once signed off. |
| `out-of-scope.md` | What this project is deliberately not doing, so nobody relitigates it. |
| `api/` | What consumers of the API need: conventions in `README.md`, every change in `changelog.md`. |
| `CHANGELOG.md` | What shipped, and when. |

For how the starter's code works, see `docs/foundation/`.

## For agents

Read `requirements/` before designing anything. Write designs to `specs/`, implementation plans to `plans/`, and anything you had to work out the hard way to `decisions/`. Keep it out of `docs/foundation/`, which describes the code the starter came with.

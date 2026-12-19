# Documentation

Two trees, split by what they describe.

|  | `docs/foundation/` | `docs/project/` |
| --- | --- | --- |
| Holds | how the starter's code works | what this project is building |
| Edit it | when you change that code | as the project grows |

## For agents

Read `docs/project/requirements/` before designing anything, and `docs/foundation/` before touching a foundation feature.

Write designs to `docs/project/specs/`, implementation plans to `docs/project/plans/`, and anything you had to work out the hard way to `docs/project/decisions/`.

## Foundation map

| File | What it answers |
| --- | --- |
| `foundation/README.md` | What this foundation ships, and where a change gets written down |
| `foundation/starting.md` | How to start a project, and port a template fix by hand |
| `foundation/architecture/backend.md` | How the Laravel half fits together |
| `foundation/architecture/frontend.md` | How the React half fits together |
| `foundation/deployment.md` | Getting it onto a server |
| `foundation/decisions/` | Why the starter is shaped this way |

The conventions for building features — the DataTable layer, the `x/` component library, the golden path for a new resource — live in `.ai/skills/project-conventions/`, because agents load them automatically.

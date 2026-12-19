# Cue Zone

Started from [urbanhub/laravel-foundation](https://github.com/UrbanhubInnovations/laravel-react-shadcn-template). `docs/project/README.md` records which version.

## Running it

On this machine MySQL is the Docker container `cuezone-mysql` on `127.0.0.1:3307` (start Docker Desktop first); set `DB_PORT=3307` in `.env`.

```bash
composer setup      # install, migrate, seed, generate
composer dev        # serve, queue, scheduler, Reverb and Vite together
```

## Where things live

| You want to | Go to |
| --- | --- |
| Understand a starter feature | `docs/foundation/` |
| Write down what this project needs | `docs/project/requirements/` |
| Record a decision | `docs/project/decisions/` |
| Add a resource | `.ai/skills/project-conventions/` — the golden path |

## Porting a template fix

This project is its own repository. A fix in the template arrives by hand: read the template's changelog since the version in `docs/project/README.md`, then apply it. `docs/foundation/starting.md` has the steps.

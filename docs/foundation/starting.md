# Starting a project, and porting a fix

This repository is a starter you copy once. `foundation:init` turns the copy into a project, and nothing flows back and forth afterwards.

## Start a project

```bash
git clone <this-repo> my-app && cd my-app
composer install
php artisan foundation:init --name=acme/crm --remote=git@github.com:acme/crm.git --dry-run
php artisan foundation:init --name=acme/crm --remote=git@github.com:acme/crm.git
```

`--dry-run` prints every change and writes nothing. The real run refuses a dirty working tree (pass `--force` to run on one), so the result is one reviewable diff. If a run stops half way, undo it with `git checkout . && git clean -fd`, or re-run with `--force`.

Init then:

1. deletes the demo (the Products resource, the Staff panel and the mobile demo);
2. replaces every project-owned file with a blank stub, and fills `{{name}}`, `{{slug}}`, `{{title}}`, `{{template_version}}` and `{{date}}`;
3. rebrands `composer.json`, `package.json`, the web manifest and `APP_NAME`;
4. deletes the files only the template needs, itself and its manifest last;
5. points `origin` at `--remote`, or removes an `origin` that points at the template, so a stray `git push` cannot land there;
6. creates `.env` when missing, installs dependencies, runs codegen and `migrate:fresh --seed`.

Pass `--no-install`, `--no-db` or `--no-git` to skip a step. Git history is left alone. For a clean history, run `rm -rf .git && git init` before the first commit.

Then write the requirements in `docs/project/requirements/`.

## Port a template fix by hand

1. Find the base: `docs/project/README.md` says which template version the project started from.
2. Read the template's `CHANGELOG.md` since that version. Each release lists under **Porting notes** what a project has to do by hand.
3. Apply the change. For a code fix, add the template as a remote, fetch it, and `git cherry-pick` the commit; or re-apply the diff by hand where the project has diverged.
4. Run the project's own gates: `composer lint`, `php artisan test --compact`, `pnpm types` and `pnpm test`.

The `Foundation*` and `Project*` names, `routes/foundation/` and `docs/foundation/` mark the code that came with the starter. A fix usually lands there, away from the project's own code.

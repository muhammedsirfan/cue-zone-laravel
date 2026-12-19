# deploy/

Reference server files for the release-directory layout in `docs/foundation/deployment.md`. Copy what you need and edit in place.

```bash
DEPLOY_HOST=server DEPLOY_PATH=/var/www/app DEPLOY_USER=app deploy/deploy.sh [ref] [--seed]
```

- `DEPLOY_HOST` is an ssh target with root, `DEPLOY_USER` owns the app, and `DEPLOY_PATH` holds `releases/`, `shared/{.env,storage,tmp}` and the `current` symlink. The script refuses to run when any is unset.
- It ships `git archive <ref>` (default `HEAD`), builds on the server, migrates with `--isolated`, flips `current`, restarts the enabled units, keeps three releases and prints the rollback commands.
- It refuses a `shared/.env` that is readable by group or others, or that sets `APP_ENV=local` or turns debug on, and refuses to migrate unless the new release reports `app.env` as `production` and `app.debug` as false.
- `current` flips in a call of its own. Reload, `queue:restart`, unit restarts and pruning run after it, report failures and exit non-zero, but never remove the live release. Pruning keeps three releases and never `current` or the previous one.
- Better: give the code a separate deploy-owner account (say `deploy`) and keep the runtime user (`DEPLOY_USER`, the php-fpm pool and the units) a different one. Releases are then owned by `deploy`, group-readable by the runtime user, and only `shared/` is writable by it, so a compromised request cannot rewrite the code it runs. With this split the prune's `runuser` calls must run as the deploy-owner too. The script keeps one account for simplicity; split it by changing the `install`, `tar` and build `runuser` calls to the deploy-owner and leaving the units on the runtime user.
- `systemd/`: `app-<role>@<name>` units, where the instance name is the app user and the directory `/var/www/<name>`. The units run with `ProtectSystem=strict` and write only to `shared/`. Copy to `/etc/systemd/system/`, then `systemctl enable --now app-queue@<name> app-queue-long@<name> app-reverb@<name> app-schedule@<name>.timer`.
- `nginx/`, `php-fpm/`: examples for the web tier. nginx drops requests for any host but yours (`default_server`, `return 444`), so a forged `Host` cannot poison reset links. Replace `example.com`, `app` and the paths.
- `cloudflare/`: optional. `refresh` keeps nginx's trusted Cloudflare ranges current; install it as `/usr/local/sbin/cloudflare-refresh` (root, 0700) with its service and timer.

nginx must be in the app group (`usermod -aG <app user> www-data`): files are created with umask 027, so public uploads are 0750 directories nginx cannot otherwise enter.

Backups stay with `spatie/laravel-backup`.

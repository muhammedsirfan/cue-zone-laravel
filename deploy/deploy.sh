#!/usr/bin/env bash
# Deploy a git ref from a local checkout to a server, as a new release directory.
#
#   DEPLOY_HOST=server DEPLOY_PATH=/var/www/app DEPLOY_USER=app deploy/deploy.sh [ref] [--seed]
#
# DEPLOY_HOST     ssh target with root on the server (an ssh config alias is best).
# DEPLOY_PATH     absolute app directory holding releases/, shared/ and the current symlink.
# DEPLOY_USER     unprivileged user that owns the app and runs the build.
# DEPLOY_PHP_FPM  optional FPM service to reload (default php8.4-fpm).
#
# Ships `git archive <ref>` over ssh, so the server needs no git access. `current` flips only after
# the build and migrations succeed. See deploy/README.md.
set -euo pipefail
umask 027

usage() {
    echo "usage: DEPLOY_HOST=... DEPLOY_PATH=... DEPLOY_USER=... $0 [ref] [--seed]" >&2
    exit 64
}

REF=HEAD
SEED=""
REF_SET=0
for arg in "$@"; do
    case "$arg" in
        --seed) SEED="--seed" ;;
        -*) usage ;;
        *)
            [ "$REF_SET" -eq 0 ] || usage
            REF="$arg"
            REF_SET=1
            ;;
    esac
done

: "${DEPLOY_HOST:?DEPLOY_HOST is not set}"
: "${DEPLOY_PATH:?DEPLOY_PATH is not set}"
: "${DEPLOY_USER:?DEPLOY_USER is not set}"
HOST="$DEPLOY_HOST"
APP="$DEPLOY_PATH"
APP_USER="$DEPLOY_USER"
FPM="${DEPLOY_PHP_FPM:-php8.4-fpm}"

# Everything below is interpolated into remote shell commands, so each value is held to a safe alphabet.
valid() { [[ "$2" =~ $1 ]]; }
valid '^[A-Za-z0-9][A-Za-z0-9._@-]*$' "$HOST" || { echo "DEPLOY_HOST has unsafe characters" >&2; exit 64; }
valid '^[a-z_][a-z0-9_-]*$' "$APP_USER" || { echo "DEPLOY_USER has unsafe characters" >&2; exit 64; }
valid '^/[A-Za-z0-9._/-]+$' "$APP" && [[ "$APP" != *..* ]] || { echo "DEPLOY_PATH must be a plain absolute path" >&2; exit 64; }
valid '^[a-z0-9][a-z0-9.@-]*$' "$FPM" || { echo "DEPLOY_PHP_FPM has unsafe characters" >&2; exit 64; }
valid '^[A-Za-z0-9._/@^~-]+$' "$REF" && [[ "$REF" != -* ]] || { echo "refusing ref: $REF" >&2; exit 64; }

git fetch --quiet origin
SHA="$(git rev-parse --verify "$REF^{commit}")"
LOCK="$APP/.deploy.lock"

CONTROL_DIR="$(mktemp -d)"
SSH=(ssh -o BatchMode=yes -o ControlMaster=auto -o "ControlPath=$CONTROL_DIR/c" -o ControlPersist=120)
remote() { "${SSH[@]}" -- "$HOST" "$@"; }

HAVE_LOCK=0
RELEASE_MADE=0
FLIPPED=0
RELEASE_DIR=""
cleanup() {
    local status=$?
    trap - EXIT
    # Never remove a release that `current` points at, even if the flip happened and its confirmation was lost.
    if [ "$RELEASE_MADE" -eq 1 ] && [ "$FLIPPED" -eq 0 ]; then
        remote "[ \"\$(readlink -f '$APP/current')\" != \"\$(readlink -f '$RELEASE_DIR')\" ] && rm -rf -- '$RELEASE_DIR'" 2>/dev/null || true
    fi
    if [ "$HAVE_LOCK" -eq 1 ]; then
        remote "rmdir '$LOCK'" 2>/dev/null || true
    fi
    "${SSH[@]}" -O exit -- "$HOST" 2>/dev/null || true
    rm -rf -- "$CONTROL_DIR"
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# The release name takes its timestamp from the server, so the newest-first ordering never depends on this machine's clock.
STAMP="$(remote date -u +%Y%m%d%H%M%S)"
valid '^[0-9]{14}$' "$STAMP" || { echo "unexpected timestamp from the server" >&2; exit 1; }
RELEASE="$STAMP-${SHA:0:12}"
RELEASE_DIR="$APP/releases/$RELEASE"

echo "Deploying $REF (${SHA:0:12}) as $RELEASE to $HOST"

# The server must already be provisioned, and its .env must be private and safe for a public host.
# The php artisan check on the new release below is the authoritative one; these greps fail early.
remote "set -e
test -s '$APP/shared/.env' && test -d '$APP/shared/storage' && test -d '$APP/releases' || { echo 'shared/.env, shared/storage or releases missing: provision the server first' >&2; exit 1; }
case \"\$(stat -c %a '$APP/shared/.env')\" in *00) ;; *) echo 'refusing: shared/.env is readable by group or others (chmod 600)' >&2; exit 1 ;; esac
if grep -Eiq '^APP_ENV=.?local.?[[:space:]]*\$' '$APP/shared/.env'; then echo 'refusing: shared/.env sets APP_ENV=local' >&2; exit 1; fi
if grep -Eiq '^APP_DEBUG=.?true' '$APP/shared/.env'; then echo 'refusing: shared/.env turns APP_DEBUG on' >&2; exit 1; fi"

# One deploy at a time.
remote "mkdir '$LOCK' 2>/dev/null" || { echo "another deploy is running (rmdir $LOCK if not)" >&2; exit 1; }
HAVE_LOCK=1

# The app user can repoint `current`, so only a well-formed release path is ever reused in a command.
PREVIOUS_RAW="$(remote "readlink '$APP/current' || true")"
PREVIOUS=""
PREVIOUS_NAME="${PREVIOUS_RAW#"$APP/releases/"}"
if [ "$PREVIOUS_NAME" != "$PREVIOUS_RAW" ] && [[ "$PREVIOUS_NAME" =~ ^[0-9]{14}-[0-9a-f]{12}$ ]]; then
    PREVIOUS="$PREVIOUS_RAW"
fi

remote "install -d -o '$APP_USER' -g \"\$(id -gn '$APP_USER')\" -m 0751 '$RELEASE_DIR'"
RELEASE_MADE=1
git archive --format=tar "$SHA" | remote "runuser -u '$APP_USER' -- sh -c 'umask 027 && tar --no-same-permissions -x -C \"\$1\"' sh '$RELEASE_DIR'"

remote "runuser -u '$APP_USER' -- env HOME='$APP' RELEASE='$RELEASE_DIR' SHARED='$APP/shared' SEED='$SEED' bash -se" <<'BUILD'
set -euo pipefail
# nginx reads through the app group (see deploy/README.md), so nothing but public/ may be world-readable.
umask 027
cd "$RELEASE"
rm -rf storage
ln -s "$SHARED/storage" storage
ln -s "$SHARED/.env" .env
composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader --quiet
php artisan package:discover --ansi
# Positive check, as the app will read it: refuse anything but production with debug off.
[ "$(php artisan config:show app.env --no-ansi | tr -d ' .\r\n')" = "appenvproduction" ] || { echo 'refusing: app.env is not production' >&2; exit 1; }
[ "$(php artisan config:show app.debug --no-ansi | tr -d ' .\r\n')" = "appdebugfalse" ] || { echo 'refusing: app.debug is not false' >&2; exit 1; }
pnpm install --frozen-lockfile --silent
pnpm run build
rm -rf node_modules
if [ "$SEED" = "--seed" ]; then
    php artisan migrate --force --isolated --seed --no-interaction
else
    php artisan migrate --force --isolated --no-interaction
fi
php artisan storage:link --no-interaction
php artisan optimize --no-interaction
chmod 600 bootstrap/cache/*.php
chmod 0751 "$RELEASE"
chmod -R o+rX public
BUILD

# Flip atomically, in a call of its own: once it succeeds nothing below may remove the release.
remote "set -e
cd /
ln -sfn '$RELEASE_DIR' '$APP/current.next' && mv -T '$APP/current.next' '$APP/current'"
FLIPPED=1

# The new release is live. These steps report failure and exit non-zero at the end; none removes it.
STEPS_FAILED=0
post() {
    local what=$1
    shift
    "$@" || { echo "warning: $what failed; the new release is live, finish it by hand" >&2; STEPS_FAILED=1; }
}

post "php-fpm reload" remote "systemctl reload '$FPM'"
post "queue:restart" remote "cd / && runuser -u '$APP_USER' -- php '$APP/current/artisan' queue:restart --no-interaction"
post "unit restarts" remote "rc=0
for unit in app-queue app-queue-long app-reverb; do
    if systemctl is-enabled --quiet \"\$unit@$APP_USER.service\"; then systemctl restart \"\$unit@$APP_USER.service\" || rc=1; fi
done
exit \$rc"
# Keep three releases, and never the one `current` points at, the previous one or the new one.
post "release prune" remote "cd /
current=\$(readlink -f '$APP/current')
runuser -u '$APP_USER' -- find '$APP/releases' -mindepth 1 -maxdepth 1 -type d -name '[0-9]*-[0-9a-f]*' | sort | head -n -3 | { grep -vxF -e \"\$current\" -e '$PREVIOUS' -e '$RELEASE_DIR' || true; } | xargs -r -d '\n' runuser -u '$APP_USER' -- rm -rf --"

echo "deployed: $RELEASE_DIR"
if [ -n "$PREVIOUS" ]; then
    cat <<ROLLBACK
To roll back (migrations are not undone; check the release notes first):
  ssh $HOST "ln -sfn '$PREVIOUS' '$APP/current.next' && mv -T '$APP/current.next' '$APP/current' && systemctl reload $FPM"
  ssh $HOST "runuser -u $APP_USER -- php '$APP/current/artisan' queue:restart"
  ssh $HOST "systemctl restart app-queue@$APP_USER app-queue-long@$APP_USER app-reverb@$APP_USER"
ROLLBACK
elif [ -n "$PREVIOUS_RAW" ]; then
    echo "warning: no well-formed previous release found; check where $APP/current pointed before this deploy by hand before rolling back" >&2
fi
exit "$STEPS_FAILED"

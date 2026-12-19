# Deployment

Moved here from the README so the project's own README stays about the project.

## Production setup (Debian 13)

A single Debian 13 (trixie) server running nginx, PHP-FPM, MySQL, supervisor and **two Redis instances**. Follow the steps in order — several of them depend on the one before.

| Process | What it does | Managed by |
| --- | --- | --- |
| `nginx` | TLS, static assets, proxy to PHP-FPM and Reverb | systemd |
| `php8.4-fpm` | application requests | systemd |
| `mysql` | database | systemd |
| `redis` — port 6379 | queue, sessions, broadcasting, cache locks (`noeviction`) | systemd |
| `redis-cache` — port 6380 | cache only (`allkeys-lru`) | systemd |
| `queue:work redis` | the `default` queue | supervisor |
| `queue:work redis-long` | the `long` queue — backups, campaigns | supervisor |
| `reverb:start` | websockets, bound to `127.0.0.1:8080` | supervisor |
| `schedule:run` | the scheduled tasks in `routes/console.php` | cron, every minute |

Server-side rendering is deliberately off, so there is no `inertia:start-ssr` process — see [Notes](#notes) at the end.

### Conventions used below

Every command uses these two values. Set them once in your shell and the rest of the steps can be pasted as-is:

```bash
export DOMAIN=laravel-react-shadcn-template.test
export APP_DIR=/var/www/laravel-react-shadcn-template
```

`laravel-react-shadcn-template.test` is this project's local Herd domain, used here as the worked example. **Swap it for your real, publicly resolvable domain first** — certbot cannot issue a certificate for a `.test` name. The nginx and supervisor files below cannot read shell variables, so they show the substituted literal; change those by hand to match.

### 1. System packages

```bash
sudo apt update && sudo apt upgrade -y

# PHP 8.4 — what Debian 13 ships, and what composer.json requires.
sudo apt install -y \
  php8.4-fpm php8.4-cli php8.4-mysql php8.4-redis php8.4-gd \
  php8.4-mbstring php8.4-xml php8.4-zip php8.4-curl php8.4-intl php8.4-bcmath

# nginx, Redis, supervisor, TLS, and the image-optimizer binaries.
sudo apt install -y \
  nginx redis-server supervisor certbot python3-certbot-nginx \
  git unzip curl \
  jpegoptim optipng pngquant gifsicle webp libavif-bin

# Node 26 (Debian 13 ships 20), pnpm via corepack, and Composer.
curl -fsSL https://deb.nodesource.com/setup_26.x | sudo -E bash -
sudo apt install -y nodejs
sudo corepack enable && sudo corepack prepare pnpm@12.3.4 --activate
sudo npm install -g svgo

curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

`php8.4-redis` is not optional — `config/database.php` sets `REDIS_CLIENT=phpredis`, so the app talks to Redis through the C extension rather than a userland client.

There is no `php8.4-exif` package; `exif` ships inside `php8.4-common` and is pulled in above. Confirm the two extensions the image pipeline needs are present:

```bash
php -m | grep -E '^(exif|gd|redis)$'
```

### 2. MySQL

CI runs MySQL 8.0, so that is the engine to match. Debian 13 ships MariaDB rather than MySQL, so add Oracle's repository:

```bash
curl -fsSLO https://dev.mysql.com/get/mysql-apt-config_0.8.34-1_all.deb
sudo dpkg -i mysql-apt-config_0.8.34-1_all.deb   # select MySQL 8.0
sudo apt update && sudo apt install -y mysql-server
sudo mysql_secure_installation
```

MariaDB works too if you would rather stay on Debian's own packages — set `DB_CONNECTION=mariadb` in `.env`; `config/database.php` already has that connection.

Create the database and a least-privilege user (not `root`):

```sql
CREATE DATABASE laravel_shadcn_react_template
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER 'laravel_shadcn_react_template'@'127.0.0.1'
  IDENTIFIED BY 'a-long-random-password';

GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES
  ON laravel_shadcn_react_template.* TO 'laravel_shadcn_react_template'@'127.0.0.1';

FLUSH PRIVILEGES;
```

The schema uses JSON columns (`user_devices.topics`, `notification_campaigns.channels`, `content` and `filters`), so MySQL 5.7+ / 8.x is a hard requirement. `mysqldump` is what `spatie/laravel-backup` shells out to — it comes with `mysql-server` above.

Note that `migrate:fresh` and `db:wipe` are blocked when `APP_ENV=production` (`DB::prohibitDestructiveCommands` in `FoundationServiceProvider`). Deploys use `php artisan migrate --force`.

### 3. Redis — two instances

Cache and everything-else are split across two instances with **opposite eviction policies**, because they fail in opposite ways:

- **Cache** (`allkeys-lru`, port 6380) — under memory pressure Redis discards the least-recently-used keys. An evicted cache entry costs a recomputation, nothing more.
- **Everything else** (`noeviction`, port 6379) — queued jobs, sessions, Reverb's scaling channel and cache **locks**. An evicted job is work that silently never happens; an evicted session logs a user out; an evicted lock lets a `withoutOverlapping` task double-run. None of these may ever be discarded.

`config/cache.php` already keeps `lock_connection` on the `default` connection, so locks land on the noeviction instance even though the cached values do not.

**The persistent instance** — the packaged one, on 6379. Edit `/etc/redis/redis.conf`:

```conf
port 6379
bind 127.0.0.1 -::1
requirepass a-long-random-password

# Never discard. Deliberately no `maxmemory`: with noeviction, hitting a cap
# makes writes fail, which means dropped jobs and lost sessions. Monitor
# memory instead of capping it.
maxmemory-policy noeviction

# Jobs and sessions should survive a restart.
appendonly yes
appendfsync everysec
```

**The cache instance** — a second unit on 6380:

```bash
sudo cp /etc/redis/redis.conf /etc/redis/redis-cache.conf
sudo chown redis:redis /etc/redis/redis-cache.conf
```

Edit `/etc/redis/redis-cache.conf` so it differs in these keys:

```conf
port 6380
pidfile /run/redis/redis-server-cache.pid
logfile /var/log/redis/redis-server-cache.log
dir /var/lib/redis-cache
dbfilename dump-cache.rdb

# Evict rather than fail. Size this to what the box can spare.
maxmemory 512mb
maxmemory-policy allkeys-lru

# A cache does not need to survive a restart; skip the I/O entirely.
save ""
appendonly no
```

```bash
sudo mkdir -p /var/lib/redis-cache
sudo chown redis:redis /var/lib/redis-cache
```

Create `/etc/systemd/system/redis-cache.service`:

```ini
[Unit]
Description=Redis cache instance (allkeys-lru)
After=network.target

[Service]
Type=notify
ExecStart=/usr/bin/redis-server /etc/redis/redis-cache.conf --supervised systemd
TimeoutStopSec=30
Restart=always
User=redis
Group=redis
RuntimeDirectory=redis
RuntimeDirectoryMode=0755

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now redis-cache
sudo systemctl restart redis-server

# Both should answer, with the policies swapped.
redis-cli -p 6379 -a "$REDIS_PASSWORD" config get maxmemory-policy   # noeviction
redis-cli -p 6380 -a "$REDIS_PASSWORD" config get maxmemory-policy   # allkeys-lru
```

### 4. PHP-FPM

Uploads allow videos up to 50 MB (`config/uploads.php`), so the transport limits have to clear that with room for multipart overhead. In `/etc/php/8.4/fpm/php.ini`:

```ini
memory_limit = 512M
upload_max_filesize = 60M
post_max_size = 60M
max_execution_time = 120

; Production opcache. validate_timestamps=0 means PHP never re-stats source
; files, which is why deploys must reload FPM — see deploy.sh in step 10.
opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
```

Pool sizing in `/etc/php/8.4/fpm/pool.d/www.conf` — tune `pm.max_children` to roughly (available RAM ÷ average process size):

```ini
pm = dynamic
pm.max_children = 20
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 8
pm.max_requests = 500
```

```bash
sudo systemctl restart php8.4-fpm
```

### 5. Deploy user and first deploy

Long-running processes and the checkout belong to an unprivileged `deploy` user — never root. nginx and PHP-FPM run as `www-data`, so that group needs write access to the paths Laravel writes to:

```bash
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG www-data deploy

sudo mkdir -p "$APP_DIR"
sudo chown deploy:www-data "$APP_DIR"

sudo -u deploy git clone <your-repo-url> "$APP_DIR"
cd "$APP_DIR"
```

Write `.env` (step 6) **before** installing — the build generates typed routes by booting Laravel, so it needs a working environment. Set `DEFAULT_USER_PASSWORD` before any seed runs (`setup` and `setup:staging` migrate with `--seed`, and the admin seeder refuses an empty or weak password outside local/testing). Then:

```bash
sudo -u deploy composer run setup:production
sudo -u deploy php artisan key:generate --force
sudo -u deploy php artisan storage:link
```

Permissions on the writable paths — `storage/app/{private,public,backup-temp,firebase,purifier}`, `storage/framework`, `storage/logs` and `bootstrap/cache`:

```bash
sudo chown -R deploy:www-data "$APP_DIR"
sudo find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type d -exec chmod 2775 {} \;
sudo find "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" -type f -exec chmod 664 {} \;
```

### 6. Production `.env`

Every `APP_ENV` except `local`, `testing`, `staging`, `development` and `dev` is treated as production, so `prod`, `Production` and `live` are checked too. Until the config is safe, every web request answers 500 and a long-running worker refuses to start (`queue:work`, `queue:listen`, `schedule:run`, `schedule:work`, `reverb:start`, `horizon`, `octane:start` and its server variants): `ProductionConfigCheck` refuses `APP_DEBUG=true`, an empty or published `APP_KEY`, a published key in `APP_PREVIOUS_KEYS`, a mailer that reaches the `log` or `array` transport (also inside a failover or roundrobin list), `SESSION_SECURE_COOKIE` unset on an https `APP_URL`, and a `TRUSTED_PROXIES` entry that trusts every address (`*`, `**`, `0.0.0.0/0`, `::/0`). It lists every problem at once, in the log and in the worker's output; when `APP_DEBUG` is one of them the error page is rendered with debug off. One-shot commands are not blocked, so `key:generate`, `migrate`, `config:cache` and `down` still run; `php artisan privacy:check` reports some of the same problems from the console.

```dotenv
APP_NAME="Your App"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://laravel-react-shadcn-template.test
# Generate on the server; never reuse the key committed to .env.example.
APP_KEY=

# Staging and production never copy .env.example over an existing .env:
# `setup:staging` refuses a missing .env, and refuses APP_ENV=local or
# APP_DEBUG=true — prepare the file with APP_ENV=staging and APP_DEBUG=false.

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=laravel_shadcn_react_template
DB_USERNAME=laravel_shadcn_react_template
DB_PASSWORD=a-long-random-password

# --- Redis: persistent instance (noeviction, 6379) ---
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=a-long-random-password
REDIS_DB=0

# --- Redis: cache instance (allkeys-lru, 6380) ---
# These fall back to the keys above when unset, so both stores would otherwise
# share one server and the eviction split would do nothing.
REDIS_CACHE_HOST=127.0.0.1
REDIS_CACHE_PORT=6380
REDIS_CACHE_PASSWORD=a-long-random-password
REDIS_CACHE_DB=0

# Cache on the evictable instance; sessions, queue and locks on the durable one.
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_CONNECTION=default
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=120

QUEUE_CONNECTION=redis
# Backups (30 min) and campaign sends (15 min) run on their own queue, on a
# connection whose retry_after clears those timeouts. Without this they are
# handed to a second worker mid-run — see config/queue.php.
QUEUE_LONG_CONNECTION=redis-long

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
# What the server binds to, behind nginx.
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
# What browsers connect to.
REVERB_HOST=laravel-react-shadcn-template.test
REVERB_PORT=443
REVERB_SCHEME=https

# VITE_* values are compiled into the bundle at build time — changing one
# requires a rebuild, not just a restart.
VITE_APP_NAME="${APP_NAME}"
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"

FILESYSTEM_DISK=local
UPLOAD_DISK=public
UPLOAD_PRIVATE_DISK=local

MAIL_MAILER=brevo
BREVO_API_KEY=
MAIL_FROM_ADDRESS="noreply@laravel-react-shadcn-template.test"

# Telescope is a production dependency. Entries are already filtered to
# exceptions and failures and gated to the first user, but keep it off unless
# you are actively debugging.
TELESCOPE_ENABLED=false
AUDITING_ENABLED=true

INERTIA_SSR_ENABLED=false

PUSH_ENABLED=true
FIREBASE_PROJECT_ID=
FIREBASE_CREDENTIALS=storage/app/firebase/service-account.json
```

Use a separate Firebase project for each environment. Topic names carry no environment, so a project shared by staging and production would deliver staging campaigns to production devices.

Two things to tighten by hand while you are here:

- `config/reverb.php` ships `allowed_origins => ['*']`. Restrict it to your domain so arbitrary origins cannot open a websocket.
- `config/backup.php` writes to the `local` disk — the same server the backup protects. Add the `s3` disk to its `destination.disks` so a lost server does not take the backups with it.

### 7. nginx

`/etc/nginx/sites-available/laravel-react-shadcn-template`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name laravel-react-shadcn-template.test;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name laravel-react-shadcn-template.test;

    root /var/www/laravel-react-shadcn-template/public;
    index index.php;

    charset utf-8;

    # Must clear the 50 MB video ceiling in config/uploads.php.
    client_max_body_size 60M;

    ssl_certificate     /etc/letsencrypt/live/laravel-react-shadcn-template.test/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/laravel-react-shadcn-template.test/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    # Reverb. A regex location outranks the prefix locations below, so this
    # wins over `location /` without needing to be ordered first.
    location ~ ^/(app|apps)(/|$) {
        proxy_pass http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 3600s;
        proxy_send_timeout 3600s;
    }

    # Fingerprinted by Vite, so it is safe to cache forever.
    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
        try_files $uri =404;
    }

    # The service worker must be served from the origin root for its PWA/FCM
    # scope, and must never be cached — a stale one pins users to old assets.
    location = /sw.js {
        expires off;
        add_header Cache-Control "no-cache, no-store, must-revalidate";
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_read_timeout 120s;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    error_page 404 /index.php;
    access_log /var/log/nginx/laravel-react-shadcn-template-access.log;
    error_log  /var/log/nginx/laravel-react-shadcn-template-error.log;
}
```

```bash
sudo ln -s /etc/nginx/sites-available/laravel-react-shadcn-template /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

sudo certbot --nginx -d "$DOMAIN"
```

HTTPS is not optional here: `config/essentials.php` forces the `https` scheme in production, and Inertia's history encryption relies on `window.crypto.subtle`, which browsers only expose in a secure context.

### 8. Supervisor

`/etc/supervisor/conf.d/laravel-react-shadcn-template.conf`:

```ini
[program:app-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/laravel-react-shadcn-template/artisan queue:work redis --queue=default --sleep=3 --tries=3 --max-time=3600
directory=/var/www/laravel-react-shadcn-template
autostart=true
autorestart=true
user=deploy
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/laravel-react-shadcn-template/storage/logs/queue.log
stopwaitsecs=120

; Backups (1800s) and campaign sends (900s) get their own worker so a running
; backup never holds up a campaign. --timeout must clear the longest job.
[program:app-queue-long]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/laravel-react-shadcn-template/artisan queue:work redis-long --queue=long --sleep=5 --tries=3 --timeout=1830 --max-time=3600
directory=/var/www/laravel-react-shadcn-template
autostart=true
autorestart=true
user=deploy
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/laravel-react-shadcn-template/storage/logs/queue-long.log
stopwaitsecs=1860

[program:app-reverb]
process_name=%(program_name)s
command=php /var/www/laravel-react-shadcn-template/artisan reverb:start --host=127.0.0.1 --port=8080
directory=/var/www/laravel-react-shadcn-template
autostart=true
autorestart=true
user=deploy
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/laravel-react-shadcn-template/storage/logs/reverb.log
stopwaitsecs=10
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

### 9. Cron

The scheduler drives ten tasks in `routes/console.php` — campaign dispatch every minute, plus nightly Telescope/audit/queue/upload pruning and the UI-configured backup run. One entry in the **deploy user's** crontab (`sudo crontab -u deploy -e`) covers all of them:

```cron
* * * * * cd /var/www/laravel-react-shadcn-template && php artisan schedule:run >> /dev/null 2>&1
```

### 10. Deploying updates

`deploy.sh` at the repo root, run as `deploy`:

```bash
#!/usr/bin/env bash
set -euo pipefail

cd /var/www/laravel-react-shadcn-template

php artisan down --render="errors::503" --retry=15

git pull --ff-only

# Composer first: the Vite build boots Laravel to generate typed routes
# (Wayfinder writes resources/js/generated/, which is gitignored), so vendor/
# and a working .env have to exist before pnpm runs.
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev

# --prod is safe: everything `pnpm run build` loads (vite and its plugins,
# tailwindcss, shadcn) is a dependency. Only the test and lint toolchain
# (vitest, testing-library, msw, biome, ultracite, typescript, @types/*)
# lives in devDependencies, and the server never runs it.
pnpm install --frozen-lockfile --prod
pnpm run build

php artisan migrate --force

# optimize:clear, config:cache, event:cache, route:cache, view:cache,
# storage:link, queue:restart.
composer run cache

# opcache.validate_timestamps=0 means FPM keeps serving the old bytecode
# until it is told otherwise.
sudo systemctl reload php8.4-fpm

sudo supervisorctl restart app-queue: app-queue-long: app-reverb:

php artisan up
```

```bash
chmod +x deploy.sh
```

The two steps needing root get a narrow grant rather than running the whole script elevated — `/etc/sudoers.d/deploy`:

```sudoers
deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm
deploy ALL=(root) NOPASSWD: /usr/bin/supervisorctl restart app-queue\: app-queue-long\: app-reverb\:
```

### 10a. Release-directory deploys and systemd units

`deploy/` holds the reference files for a release-directory layout (`releases/<timestamp>-<sha>`, `shared/{.env,storage,tmp}`, a `current` symlink) as an alternative to the in-place `deploy.sh` above. See `deploy/README.md`.

- `deploy/deploy.sh [ref] [--seed]` runs from your checkout with `DEPLOY_HOST`, `DEPLOY_PATH` and `DEPLOY_USER` set. It ships `git archive` over ssh, builds on the server, migrates with `--isolated`, flips `current` atomically, restarts the units, keeps three releases and prints the rollback commands. It refuses a `shared/.env` that group or others can read, and one with `APP_ENV=local` or debug on; it also refuses to migrate unless the new release reports `app.env` as `production` and `app.debug` as false. `current` flips in its own step: a failed reload, restart or prune afterwards is reported and exits non-zero, but never removes the live release.
- `deploy/systemd/` replaces the supervisor programs of step 8 with templated units. The instance name is the app user and the `/var/www/<name>` directory: `systemctl enable --now app-queue@<name> app-queue-long@<name> app-reverb@<name> app-schedule@<name>.timer`. The timer replaces the cron entry of step 9.
- `deploy/nginx/app.conf.example` and `deploy/php-fpm/app.conf.example` are the web tier for that layout; `deploy/cloudflare/` is an optional real-IP refresh for a site behind Cloudflare.
  - The nginx example starts with `default_server` blocks that `return 444` (port 443 uses `ssl_reject_handshake on`), so a request with a forged `Host` header never reaches the app and cannot poison the reset and verification links built from it.
  - Keep `shared/.env` at mode 0600 and have PHP-FPM create files private too: add `systemctl edit php8.4-fpm` with `[Service]` and `UMask=0027`, then restart it. Under that umask the public disk creates 0750 directories, so add nginx to the app group (`usermod -aG <app user> www-data`, then restart nginx) or public uploads answer 403.
  - The units use `ProtectSystem=strict` and write only to `shared/`. Add a path to `ReadWritePaths` only for files the app writes; connecting to a MySQL or Redis socket needs nothing.
  - Recommended: use a separate deploy-owner account for the release code and a different runtime user for php-fpm and the units. Releases are group-readable by the runtime user, and only `shared/` is writable by it. `deploy.sh` uses one account (`DEPLOY_USER`) for both to stay simple; split them by changing its `install`, `tar` and build `runuser` calls.

Supervisor (step 8) remains a supported alternative; use one or the other for the same processes, never both.

### 11. Verify

```bash
# App responds and the health endpoint is up.
curl -fsS https://$DOMAIN/up

# Two Redis instances, opposite policies.
redis-cli -p 6379 -a "$REDIS_PASSWORD" config get maxmemory-policy   # noeviction
redis-cli -p 6380 -a "$REDIS_PASSWORD" config get maxmemory-policy   # allkeys-lru

# Cache writes land on 6380, sessions and jobs on 6379.
redis-cli -p 6380 -a "$REDIS_PASSWORD" --scan --pattern '*cache*' | head
redis-cli -p 6379 -a "$REDIS_PASSWORD" --scan --pattern '*queues*' | head

# Drivers resolved as intended.
php artisan about --only=drivers

# Workers and websockets alive.
sudo supervisorctl status
php artisan queue:monitor default,long

# Scheduler registered.
php artisan schedule:list

# Nothing unexpected.
tail -n 50 storage/logs/laravel-*.log
```

In the browser, confirm the websocket connects (a `wss://` request to `/app/<key>` that stays open in the network panel) and that a file upload above a few MB succeeds.

### Notes

- **SSR is off.** `config/inertia.php` explains why: every meaningful page sits behind a login, so pre-rendering buys nothing and costs a failed HTTP call per render. There is no `resources/js/ssr.tsx` and no `ssr` input in `vite.config.ts`, so `pnpm run build:ssr` has nothing extra to emit. Wiring it up is documented in that config file.
- **Reverb scaling stays off** (`REVERB_SCALING_ENABLED=false`). It exists to coordinate multiple Reverb processes over Redis pub/sub; a single server does not need it. Turn it on before you run a second Reverb process, not after.
- **Telescope and audits are the growth-prone tables.** Both are pruned by the scheduler, so a broken cron shows up first as disk usage.
- **Back up off the box.** Add `s3` to `destination.disks` in `config/backup.php`; the cadence itself is managed in the UI under Settings › Backups.

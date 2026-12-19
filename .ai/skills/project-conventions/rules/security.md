# Security hardening

Four things are on by default and are easy to break by accident. None of them announce themselves when they go wrong — a broken CSP shows an empty page with a clean server log.

| What | Where | Active |
| --- | --- | --- |
| Nonce-based CSP | `AddContentSecurityPolicy`, `config/security.php` | always, **enforced** |
| Inertia history encryption | `FoundationServiceProvider::configureInertia()` | always |
| Destructive-command block | `FoundationServiceProvider::configureDefaults()` | production only |
| Strong password policy | same | production only |

## Content-Security-Policy

`script-src` is `'self'` plus a **per-response nonce**. Stored HTML is rendered with `dangerouslySetInnerHTML` (campaign bodies, product descriptions), so if a tag ever slips past the HTMLPurifier allowlist, the nonce is what stops it executing — the attacker cannot guess it.

**The middleware order is load-bearing.** `AddContentSecurityPolicy` runs before `HandleInertiaRequests` in `bootstrap/app.php` because `Vite::useCspNonce()` is what makes `@vite` stamp the nonce onto the app's own script tags. Register it later and the first thing the policy blocks is your own bundle. It is global middleware, not in the `web` group, because an unmatched route or a maintenance 503 renders its error page without ever reaching the group. The framework's `/up` health route is covered too and renders unstyled in a browser, because the policy blocks its CDN Tailwind script, stylesheet and font; its status is unaffected, so this is accepted rather than allow-listed.

**HTML responses only.** A JSON response has no scripts to govern, and a streamed download (a backup, an access-request export) must not carry a header computed over content the middleware never sees.

### Adding an origin

A new CDN, embedded map or analytics snippet **will be blocked silently** — no server-side error, just a page that does not work. Declare its origin in **`config/project/security.php`**, which is merged over `security.csp.extra` at boot:

```php
'csp' => [
    'extra' => [
        'img-src' => ['https://cdn.example.com'],
    ],
],
```

Entries append to the matching directive, so adding a CDN keeps `'self'`, `data:` and `blob:` rather than replacing them.

`config/security.php` itself stays as shipped — that is what the project file is for. Never reach for `CSP_ENABLED=false`.

While working out what a dependency needs, set `CSP_ENFORCE=false`. That downgrades to `Content-Security-Policy-Report-Only`, which blocks nothing and reports everything. Put it back afterwards — it is not a production setting.

### Two deliberate relaxations

- **`style-src` keeps `'unsafe-inline'`.** ProseMirror and the Radix primitives under shadcn inject `<style>` at runtime; removing it breaks the editor and every popover. Inline style is a far weaker vector than inline script, which is nonce-gated.
- **The Vite dev server is allowed only when the hot file exists** — not when `app()->isLocal()`. Fast Refresh compiles with `eval`, which must never be allowed against a real build. A local machine serving built assets gets the production policy, which is the point: that is where you find violations before deploying.

The Turnstile origin (`https://challenges.cloudflare.com`) is added to `script-src` and `frame-src` only while `CAPTCHA_DRIVER=turnstile`; see `auth-and-settings.md`. The `frame-src` it creates starts from the directive's own `frame-src`, else `child-src`, else `default-src`, so adding the origin never narrows what frames were allowed.

Reverb's origin is added to `connect-src` automatically from the broadcasting config, because it runs on its own host and port and `'self'` never covers it.

`frame-ancestors` is `'none'`: the app is never meant to be framed, and a same-origin exception would still permit a self-hosted framing attack through any page that reflects a URL.

## Inertia history encryption

`Inertia::encryptHistory()` is on globally. Page props sit in browser history, so without it a shared or seized machine yields the last-viewed records by pressing Back after logout. Do not disable it per-page to fix a back-button bug — that trades the guarantee for a symptom.

## API token lifetime

`App\Support\Identity\TokenLifetime::isValid()` is registered with `Sanctum::authenticateAccessTokensUsing` in `FoundationServiceProvider`. A token whose model is in `security.tokens.idle_models` (customers; a project appends more in `config/project/security.php`) ends after `idle_days` without use (`last_used_at`, else `created_at`) or at the `max_days` cap (365 by default, 0 for none); every other token ends `staff_minutes` after creation. `idle_days=0` turns idle expiry off; production refuses to boot when that leaves no cap and no `sanctum.expiration`. A token with no `created_at` is refused. `tokens:prune` deletes the dead rows daily.

Keep `SANCTUM_TOKEN_EXPIRATION` empty: Sanctum applies it from creation to every token, so it would sign out a customer who uses the app daily. `ProductionConfigCheck` refuses to boot with it set while idle expiry is on. A new tokenable model that should live as long as it is used goes in `idle_models`; otherwise it gets the staff lifetime. `idle_models` matches `tokenable_type` through `getMorphClass()`, so adding a morph map for a model later changes that value for its existing rows and they fall back to the staff lifetime; migrate `tokenable_type` first. A class that does not exist throws a `LogicException`.

## Production-only defaults

Both live in `configureDefaults()` and are keyed to `app()->isProduction()`:

- **`DB::prohibitDestructiveCommands()`** — `migrate:fresh`, `db:wipe` and friends throw in production. If a deploy needs one, it is the deploy that is wrong.
- **`Password::defaults()`** — min 12, mixed case, numbers, symbols, and `uncompromised()` (a k-anonymity check against Have I Been Pwned). Null outside production, so tests and local seeding are not fighting it.

The asymmetry is intentional, and it is also a trap: a password rule that only exists in production cannot be exercised by the test suite. Assert on `Password::defaults()` directly if you change it.

## Known gotchas

- **A CSP violation is invisible server-side.** The symptom is a blank region, a dead button or a websocket that never connects — and nothing in the log. Check the browser console first, not `laravel.log`.
- **Registering `AddContentSecurityPolicy` after `HandleInertiaRequests`** blocks the app's own bundle. Order is the contract.
- **Push needs its two Google origins in `connect-src`.** They are listed unconditionally because the Firebase SDK refreshes the token from the _page_, and their absence is invisible until an enforced deploy quietly stops issuing tokens.
- **`CSP_ENFORCE=false` is a debugging setting**, `CSP_ENABLED=false` removes the header entirely. Neither belongs in production.
- **Password rules do not apply locally**, so "it accepted `password`" in dev proves nothing about production.
- **`privacy:check` runs in `composer setup:production`** and inspects runtime config for data-protection hazards. A failing deploy there is the check working.

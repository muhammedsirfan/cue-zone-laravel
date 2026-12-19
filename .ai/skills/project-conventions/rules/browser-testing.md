# Browser tests — Pest + Playwright

Contents: What they are for; Writing one; Setup; Verifying a change without writing a test; Authenticated pages; Known gotchas.

Real Chromium, driven by `pestphp/pest-plugin-browser`. They live in
`tests/Browser/`, carry the `browser` group, and are **excluded from the default
run**.

```bash
php artisan test --compact --group=browser          # just these
php artisan test --compact --exclude-group=browser  # everything else
```

**They do not run in CI** — a Playwright browser binary is a ~100 MB download
per run, which is not worth the Actions minutes. They are a **local gate**: run
them before pushing a UI change. The workflow excludes the group so the backend
job does not try to run them without a browser.

`--exclude-group=a,b` does **not** work. PHPUnit reads it as a single group
named `a,b`, matches nothing, and silently runs everything — repeat the flag:
`--exclude-group=demo --exclude-group=browser`.

## What they are for

Feature tests assert the Inertia *response*; Vitest asserts components in jsdom.
Neither runs the real bundle in a real browser, so a whole class of failure has
no coverage: React not mounting, a blocked or missing asset, a page that renders
server-side and then dies on hydration.

The concrete case that motivated them: an autofix rewrote
`breadcrumbs?.[breadcrumbs.length - 1]` to `breadcrumbs.at(-1)`, dropping the
optional chain and crashing `XPage` on every page without breadcrumbs. Nothing
server-side noticed, and the component tests did not either.

## Writing one

```php
it('renders the login page', function (): void {
    visit('/login')
        ->assertSee('Email address')
        ->assertNoJavaScriptErrors();
})->group('browser');
```

`visit()` comes from the plugin's `Browsable` trait, applied automatically.
`assertSee` reads the **rendered DOM**, so assert on text that only exists after
React mounts — that is what makes the test meaningful. Text present in the
server-rendered HTML proves nothing about hydration.

Pick the assertion deliberately: `Email address` is a label inside the React
component and is absent from the raw response, so it can only pass if the bundle
loaded and mounted. A document `<title>` would pass either way.

The same applies to outcomes. A login test that ends in `assertNoJavaScriptErrors()`
passes whether or not the login worked; assert on something only the signed-in
page shows, and add the negative case:

```php
visit('/login')
    ->fill('email', $user->email)
    ->fill('password', 'password')
    ->press('Log in')
    ->assertSee('Profile information');   // only reachable authenticated
```

## Setup

**A project created from this foundation needs none.** The plugins are in
`composer.json`, Playwright is in `package.json`, the suite and its group are
wired in `phpunit.xml` and `tests/Pest.php`, and `tests/Browser/` ships with
worked examples. One command runs it:

```bash
composer test:browser        # installs Chromium if missing (~1s when cached), then runs the group
```

Built assets are required — the browser loads the real bundle, so `pnpm run build`
first if the last change touched the frontend.

## Verifying a change without writing a test

`pest --agent` and this plugin combine into a one-command loop: an agent can
drive a real page and get a definitive answer instead of guessing.

```bash
vendor/bin/pest --agent='visit("/login")->assertNoSmoke();'
vendor/bin/pest --agent='visit("/login")->assertNoAccessibilityIssues();'
vendor/bin/pest --agent='visit("/login")->on()->mobile()->assertSee("Email address");'
vendor/bin/pest --agent='visit("/login")->inDarkMode()->assertNoJavaScriptErrors();'
vendor/bin/pest --agent='visit("/login")->screenshot();'
```

Worth knowing, because none of it is reachable any other way here:

| Call | Catches |
| --- | --- |
| `assertNoSmoke()` | console logs **and** JavaScript errors in one assertion |
| `assertNoAccessibilityIssues()` | axe violations at runtime — stronger than the linter, which has `noPositiveTabindex` off |
| `assertNoBrokenImages()` | images that 404, invisible to every server-side test |
| `assertScreenshotMatches()` | visual regression |
| `on()->mobile()` / `tablet()` / `desktop()` | responsive layout |
| `inDarkMode()` | the theme the `appearance` cookie selects |
| `screenshot()` | writes a PNG the agent can look at; also written automatically on failure |

Screenshots land in `Tests/Browser/Screenshots/` and are gitignored — diagnostic
output, never source.

There are ~60 assertions on `Webpage`; the four this suite uses are a fraction
of them. Prefer an existing one over `assertScript()` with hand-written JS.

## Authenticated pages

`actingAs()` authenticates THIS process; the page is fetched by another one, so
it does nothing. Sign in through the real form:

```php
signInBrowser(browserAdmin());          // helpers in tests/Pest.php

visit('/admin/dashboard')->assertNoAccessibilityIssues();
```

The session persists across later `visit()` calls in the same test.

**Sign in, then visit — never assert on the page `signInBrowser()` returns.**
That chained page races the post-login redirect, and a dashboard a11y test
written that way passed against a page carrying two real violations.

## Known gotchas

- **The page is served by a separate process.** Changing config in the test
  process does not change what the browser is served. A CSP test written the
  obvious way passes even with `script-src 'none'` — it is asserting nothing.
  Verify any environment-dependent browser test by breaking the thing it claims
  to check, and delete it if it still passes.
- **`DatabaseTruncation`, never `RefreshDatabase`.** The page is fetched over
  real HTTP by another process, which cannot see rows written inside this
  process's open transaction — a factory user created under `RefreshDatabase`
  simply does not exist as far as the browser is concerned. The suite is bound
  to truncation in `tests/Pest.php`, which commits and clears between tests.
  `tests/Browser/AuthenticationTest.php` is the worked example.
- **They need built assets.** Without `public/build`, every test times out at
  the Vite manifest rather than failing usefully.
- **Assert on post-mount text.** A `<title>` or anything in the raw HTML passes
  whether or not React booted, which is the failure these tests exist to catch.
- **Nothing runs these but you.** There is no CI job, so a browser test that
  breaks stays broken until someone runs the group locally.
- **A11y assertions only cover pages a test visits.** Adding a page to
  `AccessibilityTest` is one `visit()`; nothing generalises from the pages
  already listed.
- **Icon-only controls need `aria-label`.** A tooltip is not an accessible
  name — axe rates a nameless button `critical`. The header's theme toggle and
  settings link both shipped this way.

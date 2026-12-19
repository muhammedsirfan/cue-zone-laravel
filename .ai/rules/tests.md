---
paths:
  - "tests/**"
---

# Tests

## Tests run on real MySQL, not SQLite

The suite runs against a real MySQL database (`cue_zone_test`), configured in `.env.testing`. `composer test` creates it via `database/scripts/create-test-database.php`.

`.env.testing` is committed and must stay SELF-CONTAINED (its own APP_KEY): Laravel loads it INSTEAD of `.env` when APP_ENV=testing.

Do not add DB_* variables to `phpunit.xml`. PHPUnit `<env>` entries are set before the app boots and dotenv will not overwrite them, so anything duplicated there silently overrides `.env.testing`. `phpunit.xml` sets only APP_ENV, which is what makes `.env.testing` load at all.

`tests/TestCase::refreshApplication` refuses to run unless the database name ends in `_test` — RefreshDatabase migrates from scratch, so a misconfigured env would otherwise wipe the dev database.

Page tests render the Vite manifest: run `pnpm run build` once before the suite.

## One database per checkout

Two runs on one database deadlock and wipe each other's tables, so every checkout, git worktree and agent session that tests in parallel needs its own. `composer test:db:local` writes the untracked, gitignored `.env.testing.local` (`DB_DATABASE=<checkout directory>_test`, or pass a name with `php database/scripts/create-test-database.php --local=<name>`) and creates the database. `tests/bootstrap.php`, phpunit's bootstrap, loads that file before the app boots, so it wins over `.env.testing`; a variable exported in the shell wins over both. A checkout without the file uses `.env.testing` unchanged. The name must still end in `_test`.

## Verify a change with `--agent` instead of guessing

`pestphp/pest-plugin-agent` runs a one-off snippet against the booted app and returns a real pass/fail. Use it to check behaviour you are unsure about, before writing a permanent test or claiming something works:

```bash
vendor/bin/pest --agent='expect(\App\Enums\NotificationCategoryEnum::Security->isOptOutable())->toBeFalse();'
```

Exit code is 0 on pass, 1 on fail. Every class must be FULLY QUALIFIED — the snippet has no imports. Directory-scoped hooks do not apply, so set up anything you need inline.

With the browser plugin installed the same flag drives a real page — `visit("/x")->assertNoSmoke()`, `->assertNoAccessibilityIssues()`, `->screenshot()`. See `.ai/skills/project-conventions/rules/browser-testing.md`.

It is a probe, not a substitute. Behaviour worth keeping covered still needs a real test in `tests/`.

## Browser tests are a separate suite

`tests/Browser/` drives a real Chromium and is excluded from the default run (`--group=browser` to run it). It needs built assets, does not use `RefreshDatabase`, and does not run in CI — run it locally before pushing a UI change. See `.ai/skills/project-conventions/rules/browser-testing.md` before adding one.

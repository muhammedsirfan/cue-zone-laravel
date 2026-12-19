## Pest Agent Plugin

`vendor/bin/pest --agent='<code>'` runs a one-off Pest assertion without creating a test file — the fastest way to check that a change works: a route response, a model relationship, a rendered page, a form submission, mail firing, a screenshot, JavaScript errors.

When the user asks you to check, verify or confirm that something works, and it can be exercised on a route, page, form, model, job, mail, notification or screenshot, load the `pest-plugin-agent` skill and follow it. It covers backend and browser checks, screenshots, responsive layouts and `RefreshDatabase` pitfalls.

### Wrap the snippet in single quotes

Single quotes make the shell interpret nothing, so `$variables`, `\App\Models\User`, backticks and `!` reach PHP as written. Use double quotes for PHP strings inside:

```bash
vendor/bin/pest --agent='$user = \App\Models\User::factory()->create(); visit("/login")->type("email", $user->email)->press("Log in")->assertPathIs("/dashboard");'
```

Double outer quotes let the shell interpolate `$user` to nothing.

A snippet that needs a literal single quote goes in a file instead: plain body statements (no `<?php`, no `use`, fully qualified class names), run with `vendor/bin/pest --agent="$(cat /path/to/snippet.php)"`. The file can live anywhere, including a scratch directory.

### Browser checks

`pestphp/pest-plugin-browser` is installed, so `visit()` works in the same flow. It needs built assets (`pnpm run build`) and Chromium (`composer test:browser` installs it if missing):

```bash
vendor/bin/pest --agent='visit("/")->on()->mobile()->screenshot(fullPage: false, filename: "home-mobile");'
```

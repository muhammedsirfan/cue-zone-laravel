# Auth, settings and appearance

Authentication is **hand-rolled session auth** — no Fortify, no Breeze, no Jetstream. Users are admin-provisioned, so there is no registration: login and password reset are the only unauthenticated surfaces.

That matters most when you add to it. Several behaviours Laravel's starter kits give you for free are explicit code here, and deleting one looks harmless.

## Login

`LoginRequest::validateCredentials()` checks the password **by hand** rather than through `Auth::attempt()`, then `AuthenticatedSessionController::store()` calls `Auth::login()`. Three consequences:

- **The `Failed` event is dispatched manually.** `Auth::attempt()` normally fires it; since we do not call it, `failAuthentication()` does. Remove that and failed logins vanish from the audit trail silently — `LogAuthenticationEvent` never runs.
- **A disabled account fails identically to a wrong password.** Deliberate: the form must never disclose that an address belongs to a real-but-disabled account.
- **Rate limiting is explicit** — 5 attempts on `email|ip`, cleared on success, with a `Lockout` event so it reaches the audit trail too.
- **CAPTCHA** for the staff web login (`STAFF_CAPTCHA`) and the customer API login (`CUSTOMER_CAPTCHA`), once `email|ip` has `captcha.after_failures` (3) failures **or** the address has `captcha.ip_after_failures` (10) failures against any emails. These are their own counters (`captcha|…`, `captcha-ip|…`) with a `captcha.window_minutes` (30) decay, so three guesses a minute still reach it, and a success clears the email one but not the address one. It is checked after the lockout and before the credentials, so an unknown email, a disabled account and a real one answer alike. Web: the failure that reaches the threshold adds a `captcha` error, and `pages/auth/login.tsx` then renders `XCaptcha` (the page gets a `captcha` prop with `driver`, `site_key` and `action`). API: 422 `captcha_required` on that failure and every attempt after, see `docs/foundation/api/README.md`. Both post the answer as `captcha_token`.
- **Counted first.** `authenticateCredentials()` raises every counter before it checks anything, and a refused CAPTCHA or a success gives its slot back (`CaptchaGate::release()`), so a parallel burst sees itself in the counts. A wrong or expired answer is held against the address in `CaptchaGate` (`captcha.refusal_limit`, 10 per `refusal_window_seconds`); past that the address is refused without a provider call, and a refusal never feeds the lockout. The staff `POST /login` also has the `throttle:login` limiter (20 a minute per address, an IPv6 one by its /64).

## Login methods — per panel

A panel chooses how its users sign in with `Panel::loginMethod()` (`App\Enums\LoginMethod`): `Password` (the default from `RoutesPanel`), `EmailCode` (no password; `/login/code`) or `PasswordAndEmailCode` (the password, then a mailed code). It is code on the panel enum, not config: override `loginMethod()` and, for a login page of its own, `loginRoute()` on the `ProjectPanel` case. Per role is not supported; a user's method is their one role's panel (`User::loginMethod()`, `Password` without a role).

- **The password form** (`LoginRequest`, via `ThrottlesLogins::acceptsPassword()`, which is asked for an unknown email too so the roles lookup, and the query count, match) refuses an `EmailCode` user, and any user with no stored password, exactly like an unknown email: the same `spendUnknownEmailCheck()` hash, the same `auth.failed` answer, the same lockout and CAPTCHA counters. `validateCredentials()` alone would return false for a null password without hashing, which is a timing tell. `users.password` is nullable; `StoreUserRequest` requires a password unless the chosen role's panel is `EmailCode`.
- **The reset link** is sent only when `User::canResetPasswordByEmail()` (not the admin panel, and a method that uses a password). `PasswordResetLinkController` looks the address up and sends in `defer()`, after the response, so a real, an unknown and an `EmailCode` address answer alike in body and time.
- **`EmailCode`.** `CodeSignInController`: `GET login/code` shows the email step, or the code step once `login_code.email` is in the session (`?change=1` clears it); `POST login/code` sends with `OtpPurposeEnum::SignIn`, `deliver: false` for an address that cannot sign in this way (unknown, disabled, other method), so rows, caps, cooldown, the stashed code and the queued job match a real send; `POST login/code/verify` verifies, rechecks that the account is eligible, then `Auth::login()` and `session()->regenerate()`. A sign-in code verifies only as `SignIn`, so it cannot confirm anything else, and a wrong, expired or locked code answers with the same text whether or not the address exists. The send is gated by `OtpRequestGate` (CAPTCHA after repeated requests; `SendSignInCodeRequest` turns its coded error into a `captcha` or `email` validation error) and the `password-reset` limiter; verify has `throttle:login`, `Failed` is dispatched for the audit trail. Remember-me works here.
- **`PasswordAndEmailCode`** is pre-auth: nobody is signed in between the password and the code. After the password, `AuthenticatedSessionController::store()` regenerates the session and `SignInCodeStep::begin()` records `sign_in_code.pending` (user id, panel, remember choice, a 15 minute expiry) and mails a code of purpose `SignInStep`; it does not call `Auth::login()`, fire `Login` or write `auth.login`. `/sign-in-code` (`SignInCodeController`, in the `guest` group) works only from that pending record, shows a masked address and nothing else, and voids it when the account is disabled or moved to another panel. The store route is precognitive, so live validation never spends the code, and its form request refuses (403) without a pending step. When the code verifies, `SignInCodeStep::complete()` does `Auth::login($user, $remember)`, regenerates the session and sets `sign_in_code.verified_for` to the user id; the `Login` audit row is written then. `EnsureSignInCode` (web group) requires that marker, or a remember cookie, for any signed-in user of such a panel who is not impersonated, and signs out (redirect to `login`, 401 for JSON) a session that lacks both, such as one that predates the panel's method. A remember cookie is trusted because only this step issues one for these users, and any role change rotates `users.remember_token` (`RotateRememberToken`), which voids older cookies; a sign-in from the cookie sets the marker, so the rest of that session needs no cookie. Switching an existing panel's `loginMethod()` to `PasswordAndEmailCode` in code fires no role event, so rotate `remember_token` for that panel's users when deploying the switch. Impersonation is skipped.
- **Purposes.** The code-only form (`SignIn`), the post-password step (`SignInStep`) and confirming an action (`ConfirmAction`) are separate `OtpPurpose`s. Sends are capped, and wrong guesses budgeted, per destination **and purpose**, so nobody can use up another form's budget by asking for or guessing codes at `/login/code`. A code-only user can still be locked out of `/login/code` for the day by someone else's wrong guesses at their address; that is inherent to a per-destination budget and `otp:unlock` lifts it.
- **Confirming an action.** `password.confirm` for a user whose panel has no password (`EmailCode`) asks for an emailed code (`ConfirmAction`) on the confirm page (`mode: code`) and in `PasswordConfirmDialog` (shared prop `auth.confirmWith`): `POST confirm-password/code` mails it, `POST confirm-password` takes `code`. Such a user never confirms with a stored password hash, however stale.
- **Moving a user between panels.** `StoreUserRequest` and `UpdateUserRequest` require a password unless the chosen role's panel has none; a password-less user cannot be moved to a password panel without setting one.
- **Guest redirect.** `GuestRedirect::register()` (in `FoundationServiceProvider`) points `Authenticate`, `AuthenticateSession` and `AuthenticationException` at the `loginRoute()` of the panel whose prefix (`/{panel}/...`) matches the path, else `login`. `api/*` and `internal/*` still get 401.
- **Tests** register a panel with the other methods through `Panels::registerForTests()` (`Tests\Fixtures\Enums\LoginPanel`; `loginPanelUser()` in `tests/Pest.php`).
- The customer API has no panel: customers are a separate model and keep the password login.

## CAPTCHA

`App\Contracts\CaptchaVerifier::verify($key, $answer, $ip, $action)` returns a `CaptchaVerdict` (`Passed`, `Missing`, `Wrong`, `Expired`) and fails closed. `config/captcha.php` picks the class from `drivers` by `CAPTCHA_DRIVER`: `turnstile` (Cloudflare siteverify over `Http`, the default in production), `fake` (the answer `pass`; refused in production), and `none`, the default, for a project with no CAPTCHA, which switches the feature off rather than locking anyone out. A server that sets nothing therefore never accepts `pass`; set `CAPTCHA_DRIVER=fake` for local work (`.env.example` does). A project adds a driver in `config/project/integrations.php` (`captcha.drivers`), never in `config/captcha.php`.

- **Turnstile** never caches a success (Cloudflare accepts a token once, and a replay reads as `Expired`). A timeout, a non-2xx answer, a missing secret or a token over 2048 characters is `Wrong`. The token's `action` must be the one the sign-in asked for (`staff_login`, `customer_login`), and `CAPTCHA_HOSTNAMES` (set it in production) limits the reported hostname. Cloudflare's test keys pass outside production only; an answer flagged `result_with_testing_key` is refused in production whatever else it says.
- **Production** refuses to boot when the resolved verifier is `FakeCaptcha`, or `turnstile` (with either switch on) has no `CAPTCHA_SITE_KEY` or `CAPTCHA_SECRET`, uses one of Cloudflare's published test keys, or has an empty `CAPTCHA_HOSTNAMES`. `.env.testing` turns both switches off so the lockout tests can fail five times; `LoginCaptchaTest` turns them on.
- **CSP** adds `https://challenges.cloudflare.com` to `script-src` and `frame-src` only while the driver is `turnstile`. `XCaptcha` loads the Turnstile script only for that driver, and resets the widget after every submit (pass a changing `resetKey`).
- `captcha_token`, `captcha_key`, `secret` and `response` are hidden from Telescope (its client-request watcher records the siteverify call).
- **Code requests.** An endpoint that sends a one-time code calls `app(OtpRequestGate::class)->check($this)` from its form request's `passedValidation()` (the demo `otp/request` and `me/phone/otp` do). Once an address has requested more than `captcha.otp_after_requests` (5) codes within `otp_window_minutes` (60), it needs a `captcha_token` (action `otp_request`) or gets 422 `captcha_required`. The count is per address and ignores the number, so a known and an unknown number answer alike; `OTP_CAPTCHA=false` switches it off. The password reset endpoints are rate limited, not CAPTCHA gated.

Password reset runs through the `password-reset` limiter and **never reveals whether an address is registered**. Keep both properties. Staff self-service reset is **off by default** (`security.staff_password_reset`, `STAFF_PASSWORD_RESET`): the `staff.reset` middleware 404s the four staff routes and the login page shows no link, because an administrator resets staff passwords and admin panel users can never reset by email. A project whose other panels' staff reset their own sets it to true in `config/project/security.php`; tests that exercise the staff reset set it to true first. The customer reset page is separate and stays on.

The reset notifications are queued (every class in `App\Notifications` must implement `ShouldQueue`, an arch test enforces it): the payload holds a `SecretStash` key, never the token, `plainToken()` reads it when the mail is built, and an expired stash fails the job instead of mailing a dead link. The link is built from `APP_URL`, so a worker must run for reset mails.

## Staying signed in — three separate mechanisms

Easy to confuse, and each covers a case the others do not.

| Mechanism | Covers |
| --- | --- |
| `EnsureUserIsActive` middleware | a user **disabled mid-session** |
| `AuthenticateSession` middleware | a **password change** evicting other sessions |
| `password.confirm` middleware | a **privileged write** by someone who walked away |

`EnsureUserIsActive` runs on every authenticated request, so flipping the status switch evicts immediately rather than at session expiry. It **skips impersonated sessions** — the impersonator is the real actor, and `ImpersonateController::leave()` needs the session intact to get them back.

`AuthenticateSession` is what makes `Auth::logoutOtherDevices()` actually evict; on its own that call only re-hashes the password and fires an event. Appended in `bootstrap/app.php`.

## Changing a password

`PasswordController::update()` does three things beyond saving the hash, and all three are load-bearing:

```php
$user->update(['password' => $request->password]);
$user->forceFill(['remember_token' => Str::random(60)])->save();   // kills remember-me
Auth::logoutOtherDevices($request->string('password')->value());   // kills other sessions
$request->session()->regenerate();
```

Someone changes their password because they think a session was stolen. Without the token rotation the thief's remember-me cookie survives indefinitely, and without `logoutOtherDevices` their session survives its rolling lifetime — the change would give assurance it did not deliver.

## Step-up confirmation

`password.confirm` guards privileged writes: user and role writes, backup download, and the resource `store`/`update`/`destroy` actions in each panel's route file.

```php
Route::resource('examples', ExampleController::class)
    ->middlewareFor(['store', 'update', 'destroy'], 'password.confirm');
```

Reads stay unguarded — a step-up on every page view trains people to type their password reflexively, which is the opposite of the point. The settings password form is also exempt, because `PasswordUpdateRequest` already requires the current password.

## Logout

`Auth::logout()` + `session()->invalidate()` + `regenerateToken()` — plus **`Inertia::clearHistory()`**. Invalidating the session does not touch the history state Inertia cached in the browser, so without it the Back button re-renders the signed-out user's pages from local data. Pairs with the global `Inertia::encryptHistory()` (see `rules/security.md`).

## Settings

`app/Http/Controllers/Settings/` — profile, password, appearance, notification preferences, inbox, backups. Pages under `resources/js/pages/settings/` render inside `layouts/settings/layout.tsx`, a persistent layout: `{children}` is keyed by `page.component` so each page fades in while the nav itself never remounts. Reuse that pattern for any persistent-layout section.

## Appearance

Light/dark/system, stored in an `appearance` cookie that is **exempt from encryption** in `bootstrap/app.php` — the client reads it before hydration to avoid a flash of the wrong theme, so it cannot be encrypted. `HandleAppearance` shares it server-side; `use-appearance.tsx` owns it client-side. The default for a visitor with no cookie is `appearance.default` (`APP_DEFAULT_APPEARANCE`, or `config/project/appearance.php`): the server paints it and writes it to `<html data-default-appearance>`, which the hook reads, so there is one source and no flash. Do not add a second copy to `AppSettings`. `sidebar_state` and `viewer_timezone` are exempt for the same reason.

## Brand colours

One hex, `themeColor` in `resources/js/config/app.ts`, drives `--primary`, `--ring`, `--sidebar-primary`, `--sidebar-ring` and their foregrounds in both schemes (`lib/theme-color.ts` sets them inline on `<html>` at boot), so buttons, focus rings, charts, links and the progress bar follow it. Other tokens (sidebar background, accent, `--chart-*`) are overridden in `resources/css/project.css`, which `app.css` imports after its palette; never edit the palette in `app.css`. Logos load through `<img>`: `dark:brightness-0 dark:invert` whitens a coloured logo in dark mode, and `menu.collapsedLogo` (`/logo-mark.svg`) is the icon-rail mark. The browser toolbar colour is `appearance.chrome.light` / `.dark` (`config/project/appearance.php`); keep the manifest's `theme_color` and `background_color` equal to `light`, which `PwaTest` checks.

## One-time codes

`App\Support\Otp\OtpService` sends and checks codes by email or SMS for any purpose. A project adds purposes in its own enum implementing `App\Contracts\OtpPurpose` (string-backed, and every `value` unique across all such enums, because rows are keyed by the value alone and a clash would let one purpose's code verify another); the foundation has `OtpPurposeEnum::SignIn` and `Verify`.

```php
$otp->send(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone, deliver: $accountExists);
$otp->verify(OtpPurposeEnum::SignIn, OtpChannelEnum::Sms, $phone, $code)->assertVerified();
```

- **Storage.** `one_time_codes` holds HMACs of the code and the destination (`OneTimeCode::hash()`, under a subkey of the app key, and also checked under `app.previous_keys` so an APP_KEY rotation does not orphan rows), never the values. A mail and an SMS both go through a queued job carrying a `CodeStash` key, so the payload, subject and logs never hold the code; an SMS text is one unbroken run of six digits so `LogSmsTransport` masks it. A gateway failure fails `SendOneTimeCodeSms` (fixed message, destination masked in the log) and lands in `failed_jobs`, never in the response. With `QUEUE_CONNECTION=sync` it still surfaces inline, so use a real queue where the gateway can fail.
- **Scoping.** A code verifies once, only for the purpose, channel and destination it was sent for. A new send retires the previous code of the same purpose and source only; a send from another source leaves the owner's pending code valid. `verify` compares every pending, unexpired, unlocked code in constant time, and a success retires the rest.
- **Attempts.** Only a wrong code counts, once, on the newest open code, toward `max_attempts` per code and `max_wrong_per_day` per destination and purpose per display day across codes (asking for a new code never resets it; at the ceiling even the right code is refused). A locked, expired or missing challenge answers without counting. The answer never says how many attempts are left, and a wrong code and a missing challenge return the same body.
- **Send caps** (`config/security.php` `otp.limits`, tuned in `config/project/security.php`): cooldown and per-hour per destination and source; per-hour and per-day across sources per destination, and per-day per source and destination (so one source cannot use up another's budget); per-hour per source across destinations; and for SMS app-wide `sms_per_hour` and `sms_per_day` (a warning without the number is logged when one is hit). `OTP_SMS_COUNTRY_PREFIXES` limits SMS to listed calling codes. A source is the IP, an IPv6 address by its /64 (the `mobile-auth` limiter keys the same way). A cap below 1 is off. The caps are read under non-blocking cache locks (the app-wide one waits briefly), so a parallel request counts as a cooldown hit; the cache store must be shared by all servers: `ProductionConfigCheck` refuses `array`, and `file` is not shared between hosts. `php artisan otp:unlock {destination}` lifts a destination's caps.
- **No account enumeration.** For a destination with no account, call `send(..., deliver: false)`: the row, the caps, the answer, the `CodeStash` write and the queued job (`SendOneTimeCodeSms` or `SendOneTimeCodeEmail`, a no-op for the unknown one) match a real send, and only the message is skipped.
- **Fixed code.** `OTP_FIXED_CODE` (six digits) replaces the random SMS code for an exact listed number or a prefix of at least eight digits after the `+` in `OTP_FIXED_CODE_DESTINATIONS`, in local, testing and development only (not staging), and sends no SMS. `ProductionConfigCheck` refuses to boot with it set.
- **Errors** are coded `otp_invalid`, `otp_expired`, `otp_locked` (all through `OtpVerification::assertVerified()`), `otp_resend_too_soon`, `otp_send_limit` (with `Retry-After`) and `otp_destination_not_allowed`.
- **Privacy and retention.** `OneTimeCodeSource` erases a user's or customer's rows by the hash of their email; a project that sends to a phone number calls `OtpService::unlock()` from its own eraser. `otp:prune` runs daily whatever `privacy.enabled` says.

## Known gotchas

- **`Auth::attempt()` is not used.** Anything that assumes it fired — events, throttling, the `Attempting`/`Failed` pair — has to be wired by hand.
- **`AuthenticateSession` early-returns when there is no authenticated user**, which is the case on the login request itself. The session is stamped on the _first_ request after login, so a password changed inside that window is not detected.
- **Removing `Inertia::clearHistory()` from logout** leaves the previous user's pages reachable via Back. Nothing fails; the data is just still there.
- **Do not add `password.confirm` to reads.** It normalises password prompts.
- **The `appearance` cookie must stay unencrypted**, along with `sidebar_state` and `viewer_timezone`. Encrypting one produces a theme flash, not an error.
- **There is no registration route.** If you add self-signup, revisit the disabled account behaviour above — it currently assumes every account was provisioned.

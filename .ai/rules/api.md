---
paths:
  - "routes/api.php"
  - "routes/foundation/api.php"
  - "routes/foundation/mobile.php"
  - "routes/foundation/shared.php"
  - "app/Http/Controllers/Api/**"
  - "app/Http/Resources/**"
  - "app/Http/Middleware/{AssignRequestId,SetApiLocale,EnsureCustomer,EnsureNotCustomer,Idempotent}.php"
  - "app/Support/Api/**"
  - "routes/demo/mobile.php"
  - "app/Http/Controllers/Demo/Mobile/**"
  - "app/Providers/MobileApiServiceProvider.php"
  - "config/mobile.php"
  - "config/project/mobile.php"
---

# Public API

## Two JSON surfaces, deliberately separate — `api/` vs `internal/`

`api/*` (routes/api.php, registered via `withRouting(api: ...)`) is the **stateless, token-authenticated public API** for clients that are not this app's browser session: mobile apps and third parties. It is guarded by `auth:sanctum` bearer tokens, has no session and no CSRF.

`internal/*` (routes/foundation/shared.php, inside the `web` group) is the **browser's own XHR surface** — the file uploader, device registration for web push, and the notification inbox. Session-authenticated and CSRF-protected, exactly like the Inertia pages that call it.

These were once both under `api/`, which meant the prefix a real API client needs was occupied by routes requiring a session cookie. Do not merge them back. A new endpoint belongs under `internal/` if the answer to "does the React app call this?" is yes, and under `api/v1` if a phone calls it.

Both prefixes are matched by `shouldRenderJsonWhen()` in bootstrap/app.php, so neither can fall through to an HTML or Inertia error page. Add any new JSON prefix there too.

## Version from the first endpoint, never edit a shipped version

Everything sits under `api/v1` with route names `api.v1.*`. A shipped mobile client cannot be redeployed with the server, so a breaking payload change means adding `v2` alongside — never editing `v1` in place. Additive changes (a new nullable field) are fine in place.

## Responses go through Eloquent API Resources

Public endpoints return a `JsonResource` (see `app/Http/Resources/DeviceResource.php`), not a hand-built array. Resources are the one place that decides what leaves the system, which is what keeps two rules enforceable in one spot:

- **Never expose the numeric `id`.** Models route and identify by `uuid` (`HasUuid`). The one `id` an API response carries is the token list's, and it is an HMAC (`OpaqueTokenId`), not the row id.
- **Never echo a credential back** — an FCM token, an API token, a hash. The client already has it, and reflecting it turns any log or proxy into a leak. `DeviceResource` omits `token` for exactly this reason.

`internal/*` endpoints hand-build their arrays instead, which is fine: they answer to our own frontend, which is versioned with them. The rule is for `api/*`, where the client is not ours.

## Reuse the domain logic, don't fork it

`Api\V1\DeviceController` and the browser's `Api\DeviceController` share no logic: both call `UserDevice::register()` and `TopicSubscriber::syncDevice()`. Only auth and presentation differ. Keep it that way — a second copy of a registration rule is how the two surfaces silently drift apart. The customer endpoints follow the same rule: `LoginRequest` and `CustomerLoginRequest` share `ThrottlesLogins`, staff and customer devices share `HasPushToken`, and the customer password reset is one class (`CustomerPasswordReset`) behind both the JSON API and the web page.

## Ownership vs capability

Device endpoints run no `GateHelper` check: registering _your own_ device is an ownership concern, and every query is scoped to `$request->user()`. Use `GateHelper`/policies when the action touches a _record someone else owns_; scope by user when it touches the caller's own. The customer API is self-scoped the same way and has no policies.

## Customers are not users, and their tokens must not cross

`/api/v1/customer/*` serves the mobile app's **customers** (`customers` table), a different identity from the staff `users`. Sanctum's `auth:sanctum` accepts any token, so two middleware keep the populations apart:

- Every authenticated customer route passes through `customer` (`EnsureCustomer`): the user must be an active `Customer` and the token must carry ability `customer`. It re-checks the account on every request, so disabling or erasing a customer takes effect on tokens already issued.
- The staff `api/v1` group passes through `customer.not` (`EnsureNotCustomer`), which lets only `App\Models\User` through, so a customer token, or a token for any tokenable model added later, never reaches a route written for dashboard users.

Adding a route: put it in `routes/foundation/mobile.php` inside the `['auth:sanctum', 'customer', 'throttle:mobile-api']` group, scope every query to `CurrentCustomer::of($request)`, and return a resource. Never put a customer route in the staff group or the reverse.

## Cross-cutting behaviour of `api/*`

- **Request id.** `AssignRequestId` is global (a 404 for an unknown `api/*` path never reaches route middleware). It accepts a UUID or ULID from `X-Request-Id`, otherwise generates one, and echoes it. `ApiErrorBody` adds `request_id` to every JSON error and, with `APP_DEBUG=false`, says `"Not found."` for every 404 — Laravel's model-binding message names our classes.
- **One `respond()` callback.** Laravel keeps a single `$exceptions->respond()` callback, and `bootstrap/app.php` already uses it for the 419 redirect. Extend that closure; a second `respond()` call silently replaces the first.
- **Idempotency.** Put `idempotent` on any customer POST that creates something, after the auth middleware: the key is scoped to the caller, so a route without a user throws a `LogicException`. `except=` takes top-level, non-semantic field names only (a dotted name throws). Two routes are exempt: `auth/register`, whose response carries a bearer token that must never be stored in the cache, and `me/avatar`, which replaces the stored image, so a retry has the same effect. The staff `POST api/v1/devices` is outside this rule: `UserDevice::register()` is an upsert keyed on the user and `device_id`, so a retry updates the same row. Only 2xx responses are stored (24 hours, per key, caller, route and route parameters), a replay with a different body is 409, and failures are never stored.
- **Named limiters.** `mobile-api`, `mobile-auth`, `mobile-devices`, `mobile-public`, `staff-api` and `staff-devices` live in `MobileApiServiceProvider`. Every `api/` route uses one (`tests/Feature/Api/ApiThrottleContractTest.php` fails otherwise). Use them instead of `throttle:N,1`, which keys authenticated requests by the numeric id and would let staff user #1 and customer #1 share a bucket. The web routes' limiters live in `FoundationServiceProvider::configureRateLimiting()`; `tests/Feature/Foundation/SharedRouteThrottleTest.php` fails on any route that names an unregistered one. Every route that checks the current password shares `password-check`, so splitting them would multiply the guesses allowed.
- **Locale.** `SetApiLocale` limits `Accept-Language` to `config('mobile.locales')` and always sets a locale, so a long-lived worker never carries one request's language into the next.

## Erasure is a command, not an endpoint

`DELETE /customer/me` only requests erasure: it disables the account, revokes every token and queues a `customer_erasure_requests` row. `php artisan customers:erase` (`CustomerEraser`) removes the data once an operator has decided retention duties allow it — the stance `.ai/rules/privacy.md` takes for staff. A table that holds customer data implements `ErasesCustomerData` and is registered in `config/project/mobile.php` under `erasers`; do not add it to the staff `PersonalDataRegistry`, whose sources are written against `users`.

## OpenAPI is committed and tested

`docs/foundation/api/openapi.json` is generated by Scramble from the routes, requests and resources, and `OpenApiExportTest` fails when it is stale. After changing a customer route, request or resource:

```bash
APP_ENV=testing php artisan scramble:export --path=docs/foundation/api/openapi.json
```

## The demo never leaks into the foundation

`mobile-demo` (registration, OTP, profile, products, content) lives in demo-owned paths and is deleted by `foundation:init`. Foundation code must not reference `Demo\Mobile`, `App\Models\Demo`, `Database\Factories\Demo` or `Database\Seeders\Demo`; `MobileDemoIsolationTest` enforces it. A demo table that holds customer data registers itself as an eraser in `config/project/mobile.php`, never in `config/mobile.php`.

## Throw coded API errors with ApiException::of
Every `api/*` error is `{message, code, meta, errors?, request_id}`. Throw `ApiException::of(Code::X, meta)` instead of `abort()` or a hand-built JSON error. Add a case to `ProjectApiError` (foundation codes go in `FoundationApiError`), give it a status, and add its key to `lang/en/api.php` and `lang/ar/api.php` (`TranslationParityTest` fails otherwise). Codes are lower_snake and a shipped code is never renamed. Regenerate `openapi.json` after adding one.

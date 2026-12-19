---
globs: app/Support/Fcm/**, app/Jobs/SendNotificationCampaignJob.php, app/Models/UserDevice.php, app/Models/NotificationCampaign.php, resources/js/hooks/use-web-push.ts, resources/js/hooks/use-service-worker.ts, resources/js/hooks/use-install-prompt.ts, public/sw.js, resources/js/components/x/push/**, resources/js/components/x/pwa/**
---

# Push Notifications (FCM) & PWA

Web push and the installable app share one service worker, because both need the root scope and a scope can only have one controller.

## Stack

`laravel-notification-channels/fcm` → `kreait/laravel-firebase` → `kreait/firebase-php` on the server; the `firebase` npm package on the client. Everything is off until `PUSH_ENABLED=true` and the Firebase credentials are in place, so a fresh clone boots and every send short-circuits with a clear reason.

## The send layer — `app/Support/Fcm/`

| Class | Role |
| --- | --- |
| `FcmService` | The **only** class that talks to `Kreait\Firebase\Contract\Messaging`. Chunks sends, aggregates reports, retires dead tokens. |
| `PushMessage` | The payload DTO. One definition of the wire format for web, Android and iOS. |
| `DeviceAudience` | Turns a stored filter payload into a device query. |
| `TokenOutcome` | Classifies a per-token result as Delivered / Dead / Retryable. |
| `PushResult` | Aggregated `{sent, failed, deadTokens}`. |

### Two send paths, deliberately

- **Campaigns** resolve tokens in bulk and go through `FcmService`, because the per-token report is what lets us count deliveries and retire dead tokens.
- **Transactional** pushes use a normal notification (`$user->notify(new PushNotification($message))`) routed by `User::routeNotificationForFcm()`. Dead tokens there are retired by the `PruneFailedFcmToken` listener on `NotificationFailed`.

### Never prune on `invalidTokens()`

`MulticastSendReport::invalidTokens()` is implemented as a **regular expression over the error message** (`/((not.+valid)|invalid).+token/i`). Building pruning on it means one reworded server message — or a Firebase outage — can empty the device table.

Always classify with `TokenOutcome::classify()`, which keys off the exception **class**: `NotFound`, `SenderIdMismatch` and `InvalidArgument` are fatal; `QuotaExceeded`, `ServerError`, `ServerUnavailable` and `ApiConnectionFailed` are transient and must leave the device untouched.

### `sendMulticast()` is not a batch call

It expands to one HTTP v1 request per token through a Guzzle pool at the library's default concurrency of 25. `push.chunk_size` therefore bounds how long a queued job runs; it is not an API limit. Size it for job runtime, not quota.

## Data-only payloads for web

A payload carrying a `notification` block is auto-displayed by the browser **and** handed to the service worker's `onBackgroundMessage`, so the user sees the same push twice. `PushMessage::toCloudMessage()` puts the content in `data` and the worker renders it explicitly. Android and iOS keep their native config blocks, since the OS presents those.

## Model deviations to preserve

- **`UserDevice` has no `SoftDeletes` and is not `Auditable`.** A trashed row would keep its `token_hash` occupying the unique index, so re-enabling push on the same browser would collide with a row nobody can see. Registrations and heartbeats also churn far too often to audit usefully.
- **`NotificationCampaign` does not use `HasStatus`.** Its lifecycle lives in a `state` column (`CampaignStateEnum`); the trait's tinyint `status` means active/inactive everywhere else and `scopeActive()` would break.
- Devices are keyed on `(user_id, device_id)`, never on the token — the token rotates, the device id does not. Always register through `UserDevice::register()`, which upserts and reassigns a token that reappears under another user.
- **`last_used_at` and `token_refreshed_at` mean different things.** The heartbeat endpoint bumps liveness only; `token_refreshed_at` moves only when a client re-asserts the token via `getToken()` and re-posts it. Stale-token pruning keys on the latter — a client that only pings would otherwise look permanently fresh while its token quietly expired.

## Token cleanup

Four paths, split between a reversible soft-retire and a hard delete:

| Trigger | Mechanism | Effect |
| --- | --- | --- |
| Campaign send | `FcmService::retireDeadTokens()`, inline per chunk | soft (`failed_at`) |
| Transactional push | `PruneFailedFcmToken` on `NotificationFailed` | soft (`failed_at`) |
| Token unrefreshed | `push:prune-devices`, daily 03:30 | **hard delete** |
| User revokes | `DeviceController::destroy` | hard delete + topic unsubscribe |

`markFailed()` stamps `failed_at` + `failure_reason` rather than deleting, so the owner can see _why_ a device stopped receiving pushes (the "Unreachable" badge), and `register()` clears it — a browser that returns with a fresh token is live again with no manual step. `scopePushable()` filters on all three independent flags: `status` (admin disabled), `push_enabled` (user muted), `failed_at` (Firebase says dead).

`push.stale_token_days` defaults to **60**, matching Firebase's guidance that a token unrefreshed for roughly two months is stale. The command falls back to `created_at` when `token_refreshed_at` is null so a fresh row is never deleted.

## Audience resolution

`DeviceAudience` is the single source of truth for targeting: the compose page's live preview and the send job both build one from the same payload, so the number an operator sees is exactly the number sent to.

**Panel isolation comes from the actor, never the payload** — a staff operator must not be able to hand-craft filters that reach admin-panel users. The same rule applies to the recipient typeahead (`NotificationCampaignController::users()`).

An explicit `user_uuids` list is exact and suppresses the demographic filters, so a leftover selection from another audience mode cannot silently narrow a send. `CampaignAudienceEnum::pruneFilters()` owns the mode → keys map and is used by both the form request (before validating) and the controller (before persisting).

## The service worker — `public/sw.js`

Hand-rolled, plain JavaScript, served straight from `public/` at root scope. It does FCM background messages **and** PWA caching.

- Vite never processes it, so `import.meta.env` is unavailable. The Firebase config (and SDK version) are passed as a **query string at registration time** and read from `self.location.search` — see `use-service-worker.ts`.
- `getToken()` is passed our own `serviceWorkerRegistration`, so the SDK's default `/firebase-messaging-sw.js` filename does not apply.
- Caching: stale-while-revalidate for `/build/**` (content-hashed by Vite, so a stale entry can never shadow a new one), network-first for navigations with `offline.html` as the fallback. Inertia renders every page server-side, so there is no app shell to cache — a cached shell would render without its `data-page`.
- Bump `CACHE_VERSION` when the strategy or the offline page changes.

## Client rules

- Import the Firebase SDK **dynamically**, never at module scope: it touches `window` on import, so a static import breaks SSR and bloats the entry chunk.
- Every push component is mount-gated with `useHasMounted()` and auth-gated, matching `UserNotificationListener`.
- Handle each degraded state explicitly — `unsupported`, `unconfigured`, `denied`, `requires-install`. Silently rendering a dead toggle is the main way push features feel broken.
- **iOS only exposes the Push API to an installed home-screen app** (16.4+). A plain Safari tab must be told to install first.
- A denial is permanent from the page's side. Never re-prompt; the user has to change it in site settings. This is why the opt-in is a dismissible nudge in the sidebar footer (`usePushNudge`, rendered by `SidebarNudges`) rather than an automatic prompt on load.
- The device endpoints are plain JSON, not Inertia visits, so they attach the `X-XSRF-TOKEN` header from the cookie themselves.

## Adding a new broadcast notification

Add its dot-free `broadcastType()` to `TOASTED_NOTIFICATIONS` in `resources/js/components/x/realtime/user-notification-listener.tsx`, or the toast never fires. See `rules/realtime.md`.

## Gotchas

- Service workers need HTTPS (`localhost` excepted), so push cannot be tested over a plain-http `.test` domain.
- Topic sends give no per-device report, no recipient count and no pruning — Firebase does the fan-out, so the UI says so rather than showing a misleading 0. Devices subscribe by declaring `topics` at registration (`useWebPush({ topics: [...] })` on the client); `FcmService::syncTopics()` reconciles that against Firebase on every registration, which also re-subscribes a rotated token, and clears it on unregister.
- **Firebase Installation IDs.** `RegisterDeviceRequest` accepts a 22-character installation ID (`FcmDeviceToken`) as well as a registration token, and FCM HTTP v1 takes either in `message.token`. Before cutover, run IID `batchAdd` (topic subscribe) with a real installation ID on staging: a refused token is logged and left out of the stored `topics`, so the next sync retries it. An `InvalidArgument` on an installation ID is `Retryable` until its device has not re-registered (`token_refreshed_at`) for `push.invalid_installation_id_days`, then `Dead`; an owner is capped at `push.max_devices_per_owner`, and registering past it deletes their least recently used device. Delete device rows through `TopicSubscriber::releaseDevice()` so a refused unsubscribe is retried by `RetryTopicUnsubscribe`. The legacy Instance ID topic API is removed on 2027-09-29; plan a move to the FCM topic REST API before then.
- Customer devices subscribe to `customer.{category}` topics chosen by `TopicSubscriber::topicsForCustomer()` from their consent; the client declares none. `TopicSubscriber` leaves a device's stored `topics` alone while `push.enabled` is false (they record what Firebase holds), and `SyncCustomerTopicsJob` returns without doing anything while push is off (it does not retry). Run `php artisan customers:resync-topics` after enabling push to bring every device in step. A customer device is reconciled against the whole known topic set (customer and staff), not only its stored list, because a token can arrive from a device another owner signed out of without deleting; registering a token also unsubscribes and deletes a staff or customer row of the other kind holding it.
- The Firebase service-account JSON is a credential with project-wide send rights. It lives in `storage/app/firebase/` and is gitignored. The `VITE_FIREBASE_*` values and the VAPID key are public by design.
- `create.notifications` is effectively "message every user in the system", so neither `Notifications` nor `Devices` is delegatable.

## Topics carry no environment

Topic names (`category-<x>`, `customer.<x>`) contain no environment, so two environments sharing one Firebase project share topics: a staging campaign reaches production devices. Give each environment its own Firebase project (and credentials), and never point staging and production at the same one.

## Android channels and sound

`PushMessage` sets the Android notification `channel_id` from the campaign category through `push.android_channels` (Security and Account map to the app's `account` channel; anything else is `general`). The ids must match the channels the mobile app creates. With sound off, `aps.sound` and the Android `sound` are omitted, and the Android `channel_id` is `push.android_silent_channel` (default `silent`), because Android 8+ lets the channel decide the sound: the app must create that channel id with no sound (the Flutter app currently has `general` and `account` only). The channel and sound handling covers campaign and topic sends; a per-user push (`App\Notifications\PushNotification`) stays data-only and gets neither.

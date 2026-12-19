# Realtime — Reverb broadcasting + Echo (reusable)

WebSocket realtime runs on **Laravel Reverb** (server) + **Laravel Echo** (client, `@laravel/echo-react`). The layer is generic: reuse it for any feature that needs to push server → client. `Example` below is a placeholder. **Backups** (`Settings › Backups`) is the real, wired example — a queued backup broadcasts its status to the user who started it.

## Runtime prerequisites

- `BROADCAST_CONNECTION=reverb`, plus `REVERB_*` / `VITE_REVERB_*` in `.env` (see `.env.example`).
- Broadcasting is queued, so a **queue worker must run**; realtime also needs the **Reverb server**. Both are wired into `php artisan dev`: the framework registers the `queue` process and `FoundationServiceProvider::boot()` registers `reverb` via `DevCommands::artisan('reverb:start', 'reverb')`. In production run `php artisan reverb:start` + a queue worker (e.g. Supervisor/Horizon).

## Channel convention — per-user private channel

The reusable target is each user's private channel **`App.Models.User.{id}`**, authorized in `routes/channels.php` (a user may only listen on their own). Broadcast events and broadcast notifications both fan out here — don't invent a new channel per feature unless you need presence or a shared room.

## The other channel — `entity.{entity}`

A **shared** private channel per entity, carrying model lifecycle events. It is the collection-level counterpart to the per-user channel: a list screen cares that _something_ in the entity changed, not about one row. `XDataTable` subscribes and reloads its deferred prop, so tables stay live without polling.

A model opts in with `BroadcastsToEntity`:

```php
final class Example extends Model
{
    use BroadcastsToEntity;

    public function broadcastEntity(): Entity
    {
        return ProjectEntity::Examples;
    }
}
```

Three deliberate choices in that trait, all worth keeping:

- **Events are named by verb alone** (`created`, `updated`, `deleted`), not Laravel's `${Class}${Event}`. The channel already identifies the entity, so subscribers stay generic.
- **Only the key travels.** `broadcastWith()` sends `['id' => …]` and nothing else. Listeners re-fetch through the normal Inertia request, which reapplies the controller's authorization, filters and column selection — shipping the model would push attributes to every subscriber regardless of what their table may show.
- **Authorization is the entity's own read permission**, checked in `routes/channels.php` via `Entities::tryFrom()` + `Gate::allows(...Read)`. An unknown entity name is rejected. So a user can only watch what they could already list, and a new entity needs no channel code.

## Backend — broadcast an event

Extend **`app/Events/BroadcastableEvent.php`** (abstract; `implements ShouldBroadcast`, queued). It handles user-channel targeting via `toUser()`; you implement `broadcastAs()` + `payload()`.

```php
final class ExampleUpdated extends BroadcastableEvent
{
    public function __construct(User $user, private readonly Example $example)
    {
        $this->toUser($user); // one user, an array of users, or ids
    }

    public function broadcastAs(): string
    {
        return 'ExampleUpdated';
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['id' => $this->example->uuid];
    }
}

ExampleUpdated::dispatch($user, $example);
```

- Default is **queued** (`ShouldBroadcast`). When you must broadcast immediately — e.g. from **inside an already-queued job** so a "running" ping isn't stuck behind the job — also `implements ShouldBroadcastNow` (see `app/Events/BackupStatusUpdated.php`).
- **`broadcastAs()` → leading dot on the client.** Because the base sets a custom broadcast name, Echo's `App.Events.` namespace does _not_ apply — the client must listen for **`.EventName`** (leading dot), e.g. `event=".ExampleUpdated"`. Omit the dot and the toast/listener silently never fires.
- Notifications: `User` is `Notifiable`; a notification returning the `broadcast` channel is delivered to `App.Models.User.{id}` automatically (pairs with `useUserNotification` on the client).

## Frontend — listen

**SSR-critical:** Echo hooks open a WebSocket **during render**, and this app uses Inertia automatic SSR (`@inertiajs/vite`, no `ssr.tsx`). So a realtime hook called directly on a page **crashes SSR**. Two rules: `configureEcho` runs browser-only (`resources/js/lib/echo.ts`), and any component that calls an Echo hook must be **client-only** — gate it with `useHasMounted()` at the _parent_ (render the child conditionally; never call a hook conditionally).

Easiest path — the ready-made SSR-safe component (renders nothing, subscribes after mount):

```tsx
import { UserChannelListener } from "@/components/x/realtime/user-channel-listener";

<UserChannelListener<{ id: string }>
  event=".ExampleUpdated" // leading dot: matches broadcastAs(), not the App.Events namespace
  onEvent={(e) => router.reload({ only: ["examples"] })}
/>;
```

Underneath it are the hooks in **`@/hooks/use-realtime`** (centralize the channel name + auth id):

- `useUserChannel(event, cb, deps?)` — listen on the current user's private channel.
- `useUserNotification(cb, event?, deps?)` — listen for that user's broadcast notifications.
- For **arbitrary** channels, use the raw hooks from `@laravel/echo-react` (`useEcho` / `useEchoPublic` / `useEchoPresence` / `useEchoModel` / `useConnectionStatus`).
- Calling any of these hooks directly? Wrap the consumer in a `useHasMounted()` gate (see `user-channel-listener.tsx` / `connection-status.tsx` for the pattern).

`@/components/x/realtime/connection-status` renders `useConnectionStatus()` as a live badge (mount-gated; already shown in the app header via `app-header-right.tsx`).

## Pattern in practice — the backups demo

`BackupController@run` dispatches `RunBackupJob` (queued) → the job broadcasts `BackupStatusUpdated` (`running` → `success`/`failed`) to the initiating user → `settings/backups.tsx` mounts `<UserChannelListener event="BackupStatusUpdated" …>` and toasts + `router.reload({ only: ['backups'] })`. Copy this shape (queued job → `BroadcastableEvent` → `UserChannelListener`) for any "do slow work, tell the user when it's done" feature.

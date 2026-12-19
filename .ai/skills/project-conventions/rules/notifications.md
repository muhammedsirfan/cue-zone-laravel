# Notifications — campaigns, inbox, preferences

Four things share one spine: **campaigns** fan a message out over channels, **preferences** decide who is reachable, the **inbox** is the in-app channel's read side, and **unsubscribe** is the opt-out's public door.

Push transport itself (`FcmService`, `DeviceAudience`, `PushMessage`) is `rules/push-and-pwa.md`. The Brevo mail transport is `rules/backend-crud.md` → Email. This file is the campaign layer above both.

## Categories and preferences

`NotificationCategoryEnum` — `Security`, `Account`, `Service`, `Marketing` — is what an opt-out is matched against. A preference is one row per **(channel × category)** in `user_notification_preferences`.

**A missing row means subscribed.** Nothing is seeded on signup, and adding a channel needs no backfill. Never write code that assumes a row exists.

**`Security` is not opt-outable.** `isOptOutable()` is enforced both where a preference is written and where the audience is resolved, so a hand-crafted request cannot mute a sign-in alert.

Preferences are `ErasureTier::Identity`, not `Operational` — deleting them on the 90-day clock would silently flip a withdrawn consent back to opted-in and destroy the `opted_out_at` proof of when it was withdrawn.

**`Service` is push and in-app only.** `channels()` omits email, `StoreCampaignRequest` refuses a service campaign by email, and `isTopicable()` is false so it is never sent to a topic (`topicable()` is the list of categories that may be). It is opt-outable, on by default, and needs no marketing consent.

**Customers have their own table.** `customer_notification_preferences` stores the choice itself (`enabled`), because marketing is opt-in and a missing row cannot mean subscribed. A missing row means `NotificationCategoryEnum::customerDefault()`, from `campaigns.customer_defaults`. Use `Customer::acceptsNotification($channel, $category)` to build an audience and `acceptsNotificationOn()` for one customer, and check again when a queued send runs, not only when it was queued.

## Sending a campaign

```php
NotificationCampaign::create([...]);          // state: Draft
SendNotificationCampaignJob::dispatch($campaign);
```

The job fans out over `$campaign->channelCases()`, and **each channel gets its own `CampaignChannelDelivery` row**. A multi-channel send has no single truthful outcome — mail can land while push fails — so the campaign's `state`, `sent_count` and `failed_count` are roll-ups of those rows.

Roll-up rule: **any** channel failing makes the campaign `Failed`. Reporting "sent" when half the audience got nothing is the more harmful lie.

Retries are idempotent: a delivery already `Sent` is skipped, so a second attempt only picks up what did not land. A _misconfigured_ channel is not retried — three attempts at a missing API key just delays the same failure.

## Audience

`CampaignAudience` turns the stored filter payload into users and owns the three constraints every channel shares: demographic filters, **panel isolation**, and the recipient's opt-out.

Channels addressing users directly (mail) consume it. Channels addressing something a user owns (push → devices) go through `DeviceAudience`, which delegates its user-side constraints back here so the two cannot disagree. Device filters (`platforms`, `app_versions`, `active_since`) are push-only and are deliberately not applied to user-addressed channels.

Two failure modes are deliberate, not bugs:

- A campaign whose recorded author **no longer resolves** throws rather than sending unscoped.
- An author who resolves but holds **no roles** — what erasure leaves behind — reaches nobody rather than everybody.

## Customer audiences

`CampaignAudienceEnum::Customers` (consenting customers, filtered by `locales` and `platforms`) and `CustomerList` (`customer_uuids`) reach mobile-app customers through `CustomerCampaignAudience`; staff audiences never resolve a customer and these never resolve staff. Customers get `fcm` (their devices, via `CustomerDeviceAudience`), `mail` (verified email), `sms` and `database` (the inbox the customer API already serves).

- **Consent is part of the query**, so every stream sees it as it is when the queued job runs. Mail also re-checks in `CampaignMail::shouldSend()` (a withdrawn or blocked customer settles as skipped), and SMS checks per recipient.
- **Where a phone number lives is the project's call.** Bind `App\Contracts\ResolvesCustomerSmsNumbers` (`restrict()` narrows the query, `numberFor()` returns E.164) in a service provider; the default reaches nobody. `Customer::routeNotificationForSms()` goes through it.
- **SMS** goes through `SmsGate` and `SmsTransport`: `sms.daily_cap_per_number` texts per number and `sms.campaign_daily_cap` segments per business day (`DisplayTime`; 0 turns the second off). The usage row in `sms_usage_daily` is written before the per-number count. `SmsCampaignChannel` saves its cursor before each text, so a retry never texts anyone twice, and stops with `ChannelStoppedSending` when the cap is hit. `CampaignSmsEstimator` gives the dialog recipients and segments for the send day, and `StoreCampaignRequest` refuses what the dialog disables. Marketing texts end with `api.sms_opt_out` unless `campaigns.sms.opt_out_line` is off.
- **In-app** writes each chunk's rows and the `resume_after_id` cursor in one transaction, so a retry does not duplicate entries.
- **Links** (`content.fcm.action_url`, `content.database.link`) on a customer campaign go through `CampaignLink`, an allowlist: an in-app path, a deep link in a scheme from `CAMPAIGN_APP_LINK_SCHEMES` (none by default), or https (default port, no userinfo) to a host in `CAMPAIGN_APP_LINK_HOSTS`. Custom push data may not use `PushMessage::RESERVED_DATA_KEYS`, and the built-in keys win in the payload, except that custom data may set `tag` to collapse a series.
- **Categories:** Security and Account are refused for the broadcast `Customers` audience (they skip consent) and allowed for `CustomerList`; Security is never sent by SMS. The composer mirrors both in `offeredCategories` and `offeredChannels`.
- **Authority at send time:** a customer campaign reaches nobody unless its author still resolves, is not soft-deleted, and holds `create.notifications`.
- **Customer lookup** (`notifications.customers`) is super-admin only (there is no customer entity to grant), needs two characters, escapes `%` and `_`, skips blocked customers, masks emails and writes a `campaign.customer_lookup` audit row without the term.

## Adding a channel

No schema change. A new `CampaignChannelEnum` case, a class implementing `CampaignChannel`, and a line in `config/project/campaigns.php` (merged over `config/campaigns.php` at boot).

```php
interface CampaignChannel
{
    public function channel(): CampaignChannelEnum;
    public function configurationError(): ?string;   // null = ready to send
    public function reachableCount(NotificationCampaign $campaign): int;
    public function send(NotificationCampaign $campaign, Closure $onProgress): DeliveryResult;
}
```

- `configurationError()` returns a **reason**, not a bare false, so the campaign can record _how_ to fix it instead of a generic "not configured". A channel that cannot send fails on its own row; it never fails the whole campaign.
- Implementations own their batching — FCM multicasts ~100 tokens per request, which per-recipient dispatch would collapse into one request each.
- Call `$onProgress` after each chunk. It updates the delivery row and broadcasts, so the operator sees movement rather than one jump at the end.

## Topic sends

Topics **mirror categories** (`category-marketing`) rather than being free-form, because a free-text topic routes around the preference table entirely. `Security` has no topic: it must reach a specific person, not a broadcast list nobody can leave.

Customer devices join `customer.{category}` topics (`customerTopic()`), never the staff `category-*` ones, so a staff topic campaign cannot reach a customer; they join only the ones the customer consented to, through `TopicSubscriber::topicsForCustomer()`. A consent or status change queues `SyncCustomerTopicsJob`; `customers:resync-topics` fixes devices registered before this.

A topic send's audience is resolved by Firebase, so `recipients_count` is `0` — it is unknowable, not empty. Do not render it as a reach figure.

## In-app inbox

`NotificationInboxController` serves the caller's own notifications and is **self-scoped throughout** — there is no `GateHelper` check because there is no way to address anyone else's inbox. It returns JSON, not an Inertia prop, because the bell polls and re-rendering the page to refresh a badge would be wasteful.

`index` takes `?category=` (422 on an unknown value) and always returns `unread_by_category` unfiltered, so the bell can badge every category while one is open. `markAllRead` takes the same optional `category`. The full history is the shared Inertia page `notifications.index` (`/notifications`), paginated and self-scoped like the JSON inbox.

The chime (`use-notification-sound.ts`) is synthesized with Web Audio, so there is no audio file or CSP `media-src` entry. The mute lives in `localStorage` and follows other tabs through the `storage` event; nothing plays before the first user gesture. The bell plays it when a poll's unread count rises over the previous poll (`useNotificationInbox(category, onNewUnread)`), so it follows the inbox, including database-only campaign items; the first fetch and the user's own mark-read or dismiss never trigger it. Anything outside the hook that changes the inbox (the history page marking items read) dispatches `INBOX_CHANGED_EVENT` so the bell refetches.

Frontend: `notification-bell.tsx` + `use-notification-inbox.ts`, with `user-notification-listener.tsx` toasting the user's own broadcast results over the private channel (see `rules/realtime.md`).

## Unsubscribe

`NotificationUnsubscribeController` (staff) and `CustomerUnsubscribeController` are **deliberately outside `auth`**: a link that demands a login is not a working unsubscribe link. The `signed` middleware authorises it, and the URL carries no secret, so it cannot unsubscribe anyone but who it was minted for. Keep both properties if you touch it.

- **A GET never changes state.** Mail scanners and link previews open links, so GET shows a confirmation page with a form and the POST opts out. The signature covers the path, so one signed URL serves both verbs.
- `CampaignMail` adds `List-Unsubscribe` and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` on marketing mail only. The mail client's POST has no session, so the two POST routes (and only those) skip `PreventRequestForgery` with `withoutMiddleware`; `signed` stays on every route under the prefix.
- The `unsubscribe` limiter keys on subject and channel, not IP; a request with an invalid signature goes in its own per-IP bucket.
- An unknown or erased subject gets the same pages and nothing is written; a blocked customer's opt-out is stored.

## SMS transport

`App\Contracts\SmsTransport::send($toE164, $text): SmsResult` is the one way to send a text message. `config/sms.php` picks the class from `drivers` by `SMS_DRIVER` (default `none`; `.env.example` sets `log` for local development); the container resolves it as a singleton and throws `InvalidArgumentException` for an unknown driver, a registered name whose class does not exist, or a class that does not implement the contract. Register a driver in `register()` (or through `config/project/integrations.php`), never in a later provider's `boot()`, and keep its constructor cheap: `ProductionConfigCheck` resolves the transport once while the foundation provider boots, then drops that instance, so the real binding is resolved lazily on first use.

- `log` writes `sms.sent` with the number cut to its leading `+` and last two characters, every run of four or more digits (any script, with single spaces, dashes or dots between them) and every token of four or more characters holding two digits masked, so a verification code never reaches the log. `fake` records `$sent` and offers `assertSentTo()` / `assertNothingSentTo()`; `.env.testing` selects it, and a test gets the same instance from `app(SmsTransport::class)`.
- `none` sends nothing: `send()` returns `SmsResult::failed('SMS is not configured')`, never throws and never logs the number. It is the config default, so a project that sends no SMS boots in production without writing a driver.
- A project adds its gateway in `config/project/integrations.php` (`sms.drivers`: name => class), which `ProjectConfig` folds into `config/sms.php`. Do not edit `config/sms.php`.
- `ProductionConfigCheck` refuses to boot when the resolved class is `LogSmsTransport` or `FakeSmsTransport` (or cannot be resolved), whatever the driver is called, and allows `none`. A project that sends SMS needs a real driver before it can run in production.
- `SmsSegments::count($text)` returns the encoding and billed segment count (GSM-7 160/153, UCS-2 70/67, extension characters count twice); use it for cost estimates and length warnings.
- Never log a recipient number or message body outside the driver; the log driver is the only place that does, and it masks both.

## Known gotchas

- **A missing preference row means subscribed.** Code that reads preferences must treat absence as opt-in, and nothing should seed them.
- **`Security` ignores preferences** by design, in two enforcement points. Do not add a third that only checks one.
- **`recipients_count` is `0` for a topic campaign** because Firebase owns the fan-out — not because nobody was reached.
- **Progress broadcasting and the completion notification never throw.** Both run around a send that already happened, so an unreachable Reverb or mail transport would otherwise rewrite a delivered campaign as failed. Keep new side effects there wrapped.
- **The job runs on the long queue** (`queue.long_queue`) with a 900s timeout. The default connection's 90s `retry_after` is shorter than that, and the per-channel "already sent" check is not atomic across concurrent attempts — running it on the default connection is a double-delivery bug.
- **`creator()` is `withTrashed()`** so a campaign's panel stays derivable after the author is offboarded. Resolvable is not notifiable: a trashed creator is not mailed.
- **Adding a channel to `config/campaigns.php`** is editing a foundation file. Put project channels in `config/project/campaigns.php`.

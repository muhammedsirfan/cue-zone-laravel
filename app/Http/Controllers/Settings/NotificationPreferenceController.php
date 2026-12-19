<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Helpers\Toast;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotificationPreference;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A user's own push settings: which of their devices receive notifications.
 * Self-scoped, so there is no GateHelper check.
 */
final class NotificationPreferenceController extends Controller
{
    public function edit(Request $request)
    {
        return Inertia::render('settings/notifications', [
            'firebaseConfigured' => $this->isConfigured(),
            // Staff have no phone number in the foundation, so SMS is a customer-only channel.
            'channels' => array_values(array_filter(
                CampaignChannelEnum::options(),
                static fn (array $option): bool => $option['value'] !== CampaignChannelEnum::Sms->value,
            )),
            'categories' => NotificationCategoryEnum::options(),
            'preferences' => $this->preferencesFor($request->user()),
            'devices' => Inertia::defer(fn (): array => $request->user()
                ->devices()
                ->latest('last_used_at')
                ->get()
                ->map(fn (UserDevice $device): array => [
                    'uuid' => $device->uuid,
                    'device_id' => $device->device_id,
                    'device_name' => $device->device_name,
                    'platform' => $device->platform->value,
                    'platform_label' => $device->platform->label(),
                    'browser' => $device->browser,
                    'app_version' => $device->app_version,
                    'push_enabled' => $device->push_enabled,
                    'last_used_at' => $device->last_used_at?->toIso8601String(),
                    'failed_at' => $device->failed_at?->toIso8601String(),
                ])
                ->all()),
        ]);
    }

    public function updatePreferences(Request $request, TopicSubscriber $topics): RedirectResponse
    {
        $validated = $request->validate([
            'channel' => ['required', Rule::enum(CampaignChannelEnum::class)->except(CampaignChannelEnum::Sms)],
            'category' => ['required', Rule::enum(NotificationCategoryEnum::class)],
            'opted_out' => ['required', 'boolean'],
        ]);

        $category = NotificationCategoryEnum::from($validated['category']);

        // The UI renders Security locked on, but the check belongs here too: a
        // hand-crafted request must not be able to mute a security alert.
        abort_unless($category->isOptOutable(), 422, 'This category cannot be turned off.');

        UserNotificationPreference::query()->updateOrCreate([
            'user_id' => $request->user()->id,
            'channel' => $validated['channel'],
            'category' => $category->value,
        ], ['opted_out_at' => $validated['opted_out'] ? now() : null]);

        // Topics mirror categories, so leaving one has to unsubscribe this
        // user's devices too — otherwise a topic send still reaches them.
        $topics->syncUser($request->user());

        Toast::success($validated['opted_out']
            ? 'You will no longer receive these notifications.'
            : 'You will receive these notifications again.');

        return back();
    }

    /**
     * Mute or unmute one of the caller's own devices.
     */
    public function update(Request $request, UserDevice $device, TopicSubscriber $topics): RedirectResponse
    {
        $this->authorizeOwnership($request, $device);

        $validated = $request->validate([
            'push_enabled' => ['required', 'boolean'],
        ]);

        $device->update(['push_enabled' => $validated['push_enabled']]);

        // Topic sends are fanned out by Firebase against its own subscription
        // list, so `scopePushable` never sees them. Muting had to reach FCM or
        // the device kept receiving every topic campaign.
        $validated['push_enabled']
            ? $topics->syncDevice($device, $request->user())
            : $topics->unsubscribeDevice($device);

        Toast::success($validated['push_enabled']
            ? 'Notifications enabled for this device.'
            : 'Notifications muted for this device.');

        return back();
    }

    public function destroy(Request $request, UserDevice $device, TopicSubscriber $topics): RedirectResponse
    {
        $this->authorizeOwnership($request, $device);

        // Before the row goes: once it is gone we no longer hold the token, so
        // the device would stay subscribed at Firebase forever.
        $topics->releaseDevice($device);

        $device->delete();

        Toast::success('Device removed. It will no longer receive notifications.');

        return back();
    }

    /**
     * The user's opt-outs as a flat `channel.category => bool` map. Only stored
     * rows are opt-outs, so anything missing reads as subscribed.
     *
     * @return array<string, bool>
     */
    private function preferencesFor(User $user): array
    {
        return $user->notificationPreferences()
            ->whereNotNull('opted_out_at')
            ->get()
            ->mapWithKeys(fn (UserNotificationPreference $preference): array => [
                "{$preference->channel->value}.{$preference->category->value}" => true,
            ])
            ->all();
    }

    /**
     * Whether Firebase is configured well enough to send. The page uses this to
     * explain an inert toggle rather than letting it fail silently.
     */
    private function isConfigured(): bool
    {
        return (bool) config('push.enabled')
            && (bool) config('push.web.api_key')
            && (bool) config('push.web.vapid_key');
    }

    private function authorizeOwnership(Request $request, UserDevice $device): void
    {
        abort_unless($device->user_id === $request->user()->id, 403);
    }
}

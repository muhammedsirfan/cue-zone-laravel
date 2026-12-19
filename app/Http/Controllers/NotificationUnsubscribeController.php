<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\User;
use App\Models\UserNotificationPreference;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Unsubscribe from a campaign email.
 *
 * Deliberately outside `auth`: an unsubscribe link that demands a login is not
 * a working unsubscribe link. The `signed` middleware is what authorises the
 * request; the URL carries no secret of its own, so it cannot be used to
 * unsubscribe anyone but the user it was minted for.
 *
 * GET only shows a confirmation, because mail scanners and link previews open
 * links. The POST (the page's button, or a mail client's RFC 8058 one-click
 * request) records the opt-out. A user who is gone gets the same pages and
 * nothing is written, so the link reveals nothing.
 */
final class NotificationUnsubscribeController extends Controller
{
    public function show(Request $request, string $user, string $channel, string $category): View
    {
        [$channelCase, $categoryCase] = $this->resolve($channel, $category);

        $this->useLocaleOf($this->find($user));

        return view('notifications.unsubscribe', [
            'done' => false,
            'what' => $this->what($categoryCase, $channelCase),
            // The same signed URL: GET and POST share the path, so its signature is valid for both.
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(string $user, string $channel, string $category): View
    {
        [$channelCase, $categoryCase] = $this->resolve($channel, $category);

        $recipient = $this->find($user);
        $this->useLocaleOf($recipient);

        if ($recipient instanceof User) {
            UserNotificationPreference::query()->updateOrCreate([
                'user_id' => $recipient->id,
                'channel' => $channelCase->value,
                'category' => $categoryCase->value,
            ], ['opted_out_at' => now()]);
        }

        return view('notifications.unsubscribe', [
            'done' => true,
            'what' => $this->what($categoryCase, $channelCase),
            'action' => null,
        ]);
    }

    /**
     * @return array{0: CampaignChannelEnum, 1: NotificationCategoryEnum}
     */
    private function resolve(string $channel, string $category): array
    {
        $channelCase = CampaignChannelEnum::tryFrom($channel);
        $categoryCase = NotificationCategoryEnum::tryFrom($category);

        abort_if($channelCase === null || $categoryCase === null, 404);
        abort_unless($categoryCase->isOptOutable(), 422, 'This category cannot be turned off.');

        return [$channelCase, $categoryCase];
    }

    private function find(string $uuid): ?User
    {
        return User::query()->where('uuid', $uuid)->first();
    }

    private function useLocaleOf(?User $user): void
    {
        if ($user instanceof User) {
            App::setLocale($user->preferredLocale());
        }
    }

    private function what(NotificationCategoryEnum $category, CampaignChannelEnum $channel): string
    {
        return mb_strtolower("{$category->label()} {$channel->label()}");
    }
}

<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\Channels\DatabaseCampaignChannel;
use Illuminate\Notifications\ChannelManager;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;

it('resumes push after the last fully-sent chunk instead of re-sending', function (): void {
    config(['push.enabled' => true, 'push.chunk_size' => 2]);

    $devices = UserDevice::factory()->count(5)->create();
    $tokens = $devices->map->token->all();

    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Fcm])
        ->create();

    // Fail the second multicast call: the first chunk of two lands, the rest
    // throws, and the delivery row records where to resume.
    $seen = [];
    $delivered = [];
    $fail = true;

    $bindMessaging = function () use (&$seen, &$delivered, &$fail): void {
        test()->mock(Messaging::class, function ($mock) use (&$seen, &$delivered, &$fail): void {
            $mock->shouldReceive('sendMulticast')->andReturnUsing(function (mixed $message, mixed $tokens) use (&$seen, &$delivered, &$fail): mixed {
                foreach ((array) $tokens as $token) {
                    $seen[] = (string) $token;
                }

                if ($fail && count($seen) > 2) {
                    $fail = false;

                    throw new RuntimeException('FCM outage');
                }

                foreach ((array) $tokens as $token) {
                    $delivered[] = (string) $token;
                }

                $items = array_map(
                    static fn (mixed $token): Kreait\Firebase\Messaging\SendReport => tokenDelivered((string) $token),
                    (array) $tokens,
                );

                return MulticastSendReport::withItems($items);
            });
        });
    };

    $bindMessaging();

    expect(fn () => SendNotificationCampaignJob::dispatchSync($campaign))
        ->toThrow(RuntimeException::class);

    $delivery = fcmDelivery($campaign->fresh());

    expect($delivery->state)->toBe(CampaignStateEnum::Failed)
        ->and($delivery->sent_count)->toBe(2)
        ->and((int) $delivery->resume_after_id)->toBe((int) $devices->sortBy('id')->take(2)->max('id'));

    // Retry with a healthy transport: only the remaining devices are pushed,
    // and the earlier counts accumulate rather than reset.
    $bindMessaging();

    SendNotificationCampaignJob::dispatchSync($campaign->fresh());

    foreach ($tokens as $token) {
        expect(array_count_values($delivered)[$token] ?? 0)->toBe(1);
    }

    // The two devices from the fully-sent first chunk were never attempted again.
    foreach ($devices->sortBy('id')->take(2)->map->token->all() as $token) {
        expect(array_count_values($seen)[$token] ?? 0)->toBe(1);
    }

    $delivery = fcmDelivery($campaign->fresh());

    expect($delivery->sent_count)->toBe(5)
        ->and($delivery->resume_after_id)->toBeNull()
        ->and($campaign->fresh()->state)->toBe(CampaignStateEnum::Sent);
});

it('counts an in-app chunk as failed when the dispatcher throws instead of sent', function (): void {
    $users = User::factory()->count(3)->create();
    $campaign = NotificationCampaign::factory()
        ->channels([CampaignChannelEnum::Database])
        ->create();

    test()->mock(ChannelManager::class, function ($mock): void {
        $mock->shouldReceive('sendNow')->andThrow(new RuntimeException('Dispatcher down'));
    });

    $result = app(DatabaseCampaignChannel::class)->send($campaign, fn (): bool => true);

    expect($result->sent)->toBe(0)
        ->and($result->failed)->toBe($users->count() + 1);
});

it('parses registered_from in the viewer timezone rather than UTC', function (): void {
    request()->cookies->set('viewer_timezone', 'Pacific/Auckland');

    // 2026-03-09 12:00 UTC is 2026-03-10 01:00 in Auckland: inside "from
    // 2026-03-10" for the viewer, before it in UTC.
    $inside = User::factory()->create();
    $inside->forceFill(['created_at' => '2026-03-09 12:00:00'])->save();

    // 2026-03-09 10:00 UTC is still 2026-03-09 in Auckland: outside the range.
    $outside = User::factory()->create();
    $outside->forceFill(['created_at' => '2026-03-09 10:00:00'])->save();

    $uuids = CampaignAudience::fromArray(['registered_from' => '2026-03-10'])
        ->users(CampaignChannelEnum::Mail, NotificationCategoryEnum::Marketing)
        ->map(static fn (User $user): string => $user->uuid)
        ->all();

    expect($uuids)->toContain($inside->uuid)
        ->and($uuids)->not->toContain($outside->uuid);
});

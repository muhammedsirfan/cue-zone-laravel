<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use Illuminate\Support\Facades\Bus;

use function Pest\Laravel\post;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function campaignPayload(array $overrides = []): array
{
    return [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Marketing->value,
        'title' => 'Notice',
        'body' => 'The office is closed on Friday.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => false,
        ...$overrides,
    ];
}

it('refuses an in-app channel on a topic, which has no people to write entries for', function (array $channels): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), campaignPayload([
        'audience' => CampaignAudienceEnum::Topic->value,
        'channels' => $channels,
    ]))->assertSessionHasErrors('channels');

    expect(NotificationCampaign::query()->count())->toBe(0);
    Bus::assertNotDispatched(SendNotificationCampaignJob::class);
})->with([
    'in-app alone' => [['database']],
    'push and in-app' => [['fcm', 'database']],
]);

it('accepts every channel the audience offers', function (string $audience, array $channels): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), campaignPayload([
        'audience' => $audience,
        'channels' => $channels,
        'filters' => $audience === CampaignAudienceEnum::Users->value
            ? ['user_uuids' => [App\Models\User::factory()->create()->uuid]]
            : [],
    ]))->assertSessionHasNoErrors();
})->with([
    'topic push and email' => ['topic', ['fcm', 'mail']],
    'filters with in-app' => ['filters', ['fcm', 'mail', 'database']],
    'devices with in-app' => ['devices', ['fcm', 'database']],
    'users with in-app' => ['users', ['database']],
]);

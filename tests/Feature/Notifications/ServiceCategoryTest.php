<?php

declare(strict_types=1);

use App\Enums\CampaignAudienceEnum;
use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\Customer;
use App\Models\NotificationCampaign;
use Illuminate\Support\Facades\Bus;

use function Pest\Laravel\post;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function servicePayload(array $overrides = []): array
{
    return [
        'channels' => [CampaignChannelEnum::Fcm->value],
        'category' => NotificationCategoryEnum::Service->value,
        'title' => 'Notice',
        'body' => 'Your booking changed.',
        'audience' => CampaignAudienceEnum::Filters->value,
        'schedule' => false,
        ...$overrides,
    ];
}

it('treats service as push and in-app only, never a topic', function (): void {
    $service = NotificationCategoryEnum::Service;

    expect($service->channels())->toBe([CampaignChannelEnum::Fcm, CampaignChannelEnum::Database])
        ->and($service->supportsChannel(CampaignChannelEnum::Mail))->toBeFalse()
        ->and($service->isTopicable())->toBeFalse()
        ->and(NotificationCategoryEnum::topicable())->not->toContain($service)
        ->and($service->isOptOutable())->toBeTrue();
});

it('needs no marketing opt-in: a customer is subscribed to service by default', function (): void {
    $customer = Customer::factory()->create();

    expect($customer->acceptsNotificationOn(CampaignChannelEnum::Fcm, NotificationCategoryEnum::Service))->toBeTrue()
        ->and($customer->acceptsNotificationOn(CampaignChannelEnum::Database, NotificationCategoryEnum::Service))->toBeTrue()
        ->and($customer->acceptsNotificationOn(CampaignChannelEnum::Mail, NotificationCategoryEnum::Service))->toBeFalse()
        ->and($customer->acceptsNotificationOn(CampaignChannelEnum::Fcm, NotificationCategoryEnum::Marketing))->toBeFalse();
});

it('refuses a service campaign on a topic', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), servicePayload([
        'category' => NotificationCategoryEnum::Service->value,
        'audience' => CampaignAudienceEnum::Topic->value,
    ]))->assertSessionHasErrors('category');

    expect(NotificationCampaign::query()->count())->toBe(0);
});

it('refuses a service campaign by email', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), servicePayload([
        'category' => NotificationCategoryEnum::Service->value,
        'channels' => ['fcm', 'mail'],
    ]))->assertSessionHasErrors('channels');

    expect(NotificationCampaign::query()->count())->toBe(0);
});

it('accepts a service campaign on push and in-app', function (): void {
    Bus::fake();
    actingAsAdmin();

    post(route('admin.notifications.store'), servicePayload([
        'category' => NotificationCategoryEnum::Service->value,
        'channels' => ['fcm', 'database'],
    ]))->assertSessionHasNoErrors();

    expect(NotificationCampaign::query()->sole()->category)->toBe(NotificationCategoryEnum::Service);
});

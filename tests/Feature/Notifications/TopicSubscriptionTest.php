<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\DevicePlatformEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotificationPreference;
use App\Support\Notifications\TopicSubscriber;

use function Pest\Laravel\actingAs;

/**
 * Topics are derived from the owner's preferences, so a payload never carries
 * them. `$topics` here is what the CLIENT tries to send, which must be ignored.
 *
 * @return array<string, mixed>
 */
function topicPayload(array $topics = [], array $overrides = []): array
{
    return [
        'device_id' => 'device-topic',
        'platform' => DevicePlatformEnum::Web->value,
        'token' => str_repeat('k', 180),
        'topics' => $topics,
        ...$overrides,
    ];
}

/** Opts a user out of one (channel, category) pair. */
function optOut(User $user, NotificationCategoryEnum $category): void
{
    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'channel' => CampaignChannelEnum::Fcm->value,
        'category' => $category->value,
        'opted_out_at' => now(),
    ]);
}

it('subscribes a device to the categories its owner accepts', function (): void {
    fakeMessaging();

    actingAs(User::factory()->create())
        ->postJson(route('devices.register'), topicPayload())
        ->assertCreated();

    $expected = [
        NotificationCategoryEnum::Account->topic(),
        NotificationCategoryEnum::Marketing->topic(),
    ];

    expect(array_column(messagingSpy()->topicSubscriptions, 'topic'))
        ->toEqualCanonicalizing($expected)
        ->and(UserDevice::query()->sole()->topics)->toEqualCanonicalizing($expected);
});

it('never subscribes anyone to a topic they cannot leave', function (): void {
    fakeMessaging();

    actingAs(User::factory()->create())
        ->postJson(route('devices.register'), topicPayload())
        ->assertCreated();

    // Security must reach a person directly, not a broadcast list.
    expect(UserDevice::query()->sole()->topics)
        ->not->toContain(NotificationCategoryEnum::Security->topic());
});

it('ignores topics the client tries to supply', function (): void {
    fakeMessaging();
    $user = User::factory()->create();
    optOut($user, NotificationCategoryEnum::Marketing);

    // A device subscribing itself back into a category its owner left would
    // route a topic campaign straight around the preference table.
    actingAs($user)
        ->postJson(route('devices.register'), topicPayload([
            NotificationCategoryEnum::Marketing->topic(),
            'anything-else',
        ]))
        ->assertCreated();

    expect(UserDevice::query()->sole()->topics)
        ->toBe([NotificationCategoryEnum::Account->topic()]);
});

it('only subscribes to topics that are actually new', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    actingAs($user)->postJson(route('devices.register'), topicPayload())->assertCreated();

    $before = count(messagingSpy()->topicSubscriptions);

    // A second identical registration must not re-subscribe.
    actingAs($user)->postJson(route('devices.register'), topicPayload())->assertOk();

    expect(messagingSpy()->topicSubscriptions)->toHaveCount($before);
});

it('records a reduced topic list when the owner opts out', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    actingAs($user)->postJson(route('devices.register'), topicPayload())->assertCreated();

    optOut($user, NotificationCategoryEnum::Marketing);
    app(TopicSubscriber::class)->syncUser($user->fresh());

    expect(UserDevice::query()->sole()->topics)
        ->toBe([NotificationCategoryEnum::Account->topic()]);
});

it('leaves a device with no topics when its owner has opted out of everything', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    foreach (NotificationCategoryEnum::topicable() as $category) {
        optOut($user, $category);
    }

    actingAs($user)->postJson(route('devices.register'), topicPayload())->assertCreated();

    expect(messagingSpy()->topicSubscriptions)->toBeEmpty()
        ->and(UserDevice::query()->sole()->topics)->toBe([]);
});

it('unsubscribes a device before pruning deletes it', function (): void {
    fakeMessaging();
    $user = User::factory()->create();

    actingAs($user)->postJson(route('devices.register'), topicPayload())->assertCreated();

    $device = UserDevice::query()->sole();
    $device->forceFill(['token_refreshed_at' => now()->subYear()])->save();

    $this->artisan('push:prune-devices')->assertSuccessful();

    // Deleting the row alone leaves the token subscribed at Firebase, so every
    // topic send keeps addressing a device nobody owns.
    expect(UserDevice::query()->count())->toBe(0)
        ->and(array_column(messagingSpy()->topicUnsubscriptions, 'topic'))
        ->toContain(NotificationCategoryEnum::Account->topic());
});

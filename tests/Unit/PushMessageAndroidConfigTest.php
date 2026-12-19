<?php

declare(strict_types=1);

use App\Enums\NotificationCategoryEnum;
use App\Support\Fcm\PushMessage;

/**
 * @return array<string, mixed>
 */
function androidMessage(?string $actionUrl): array
{
    return new PushMessage(
        title: 'Order shipped',
        body: 'On its way',
        actionUrl: $actionUrl,
    )->toCloudMessage()->jsonSerialize();
}

it('never puts the action url in the android click_action', function (): void {
    // Android reads click_action as an intent action name, not a URL: a URL there
    // matches no activity, so tapping the notification opened nothing.
    $android = androidMessage('https://example.com/orders/1')['android'];

    expect($android['notification'])->not->toHaveKey('click_action');
});

it('carries the action url to the app as data.link', function (): void {
    // The mobile app routes a tap from data.link (or data.destination).
    expect(androidMessage('https://example.com/orders/1')['data']['link'])->toBe('https://example.com/orders/1');
});

it('keeps the android title and body so the OS can show the notification', function (): void {
    expect(androidMessage(null)['android']['notification'])->toBe([
        'title' => 'Order shipped',
        'body' => 'On its way',
        'channel_id' => 'general',
        'sound' => 'default',
    ]);
});

it('maps the category to the app channel and defaults to general', function (?NotificationCategoryEnum $category, string $channel): void {
    $message = new PushMessage(title: 'T', body: 'B', category: $category)->toCloudMessage()->jsonSerialize();

    expect($message['android']['notification']['channel_id'])->toBe($channel);
})->with([
    'security' => [NotificationCategoryEnum::Security, 'account'],
    'account' => [NotificationCategoryEnum::Account, 'account'],
    'marketing' => [NotificationCategoryEnum::Marketing, 'general'],
    'none' => [null, 'general'],
]);

it('reads the channel map from config', function (): void {
    config(['push.android_channels' => ['marketing' => 'promos']]);

    $message = new PushMessage(title: 'T', body: 'B', category: NotificationCategoryEnum::Marketing)->toCloudMessage()->jsonSerialize();

    expect($message['android']['notification']['channel_id'])->toBe('promos');
});

it('sends no sound on android or apns when sound is off', function (): void {
    $message = new PushMessage(title: 'T', body: 'B', sound: false)->toCloudMessage()->jsonSerialize();

    expect($message['android']['notification'])->not->toHaveKey('sound')
        ->and($message['apns']['payload']['aps'])->not->toHaveKey('sound');
});

it('plays the default sound on apns when sound is on', function (): void {
    $message = new PushMessage(title: 'T', body: 'B')->toCloudMessage()->jsonSerialize();

    expect($message['apns']['payload']['aps']['sound'])->toBe('default');
});

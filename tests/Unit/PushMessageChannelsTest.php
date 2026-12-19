<?php

declare(strict_types=1);

use App\Enums\NotificationCategoryEnum;
use App\Support\Fcm\PushMessage;

it('maps every notification category to the documented channel', function (): void {
    $expected = [
        'security' => 'account',
        'account' => 'account',
        'service' => 'general',
        'marketing' => 'general',
    ];

    expect(array_map(fn (NotificationCategoryEnum $c): string => $c->value, NotificationCategoryEnum::cases()))
        ->toEqualCanonicalizing(array_keys($expected));

    foreach (NotificationCategoryEnum::cases() as $category) {
        $json = new PushMessage(title: 'T', body: 'B', category: $category)->toCloudMessage()->jsonSerialize();

        expect($json['android']['notification']['channel_id'])->toBe($expected[$category->value], $category->value);
    }
});

it('lets a project replace the whole channel map', function (): void {
    config(['push.android_channels' => ['service' => 'orders']]);

    $channel = fn (?NotificationCategoryEnum $c): string => new PushMessage(title: 'T', body: 'B', category: $c)
        ->toCloudMessage()->jsonSerialize()['android']['notification']['channel_id'];

    expect($channel(NotificationCategoryEnum::Service))->toBe('orders')
        ->and($channel(NotificationCategoryEnum::Security))->toBe('general')
        ->and($channel(null))->toBe('general');
});

it('keeps the sound on both platforms by default and drops both when off', function (): void {
    $on = new PushMessage(title: 'T', body: 'B')->toCloudMessage()->jsonSerialize();
    $off = new PushMessage(title: 'T', body: 'B', sound: false)->toCloudMessage()->jsonSerialize();

    expect($on['android']['notification']['sound'])->toBe('default')
        ->and($on['apns']['payload']['aps']['sound'])->toBe('default')
        ->and($off['android']['notification'])->not->toHaveKey('sound')
        ->and($off['apns']['payload']['aps'])->not->toHaveKey('sound')
        ->and($off['apns']['payload']['aps']['alert']['title'])->toBe('T');
});

it('uses the silent channel when sound is off', function (): void {
    $channel = fn (bool $sound): string => new PushMessage(title: 'T', body: 'B', sound: $sound, category: NotificationCategoryEnum::Security)
        ->toCloudMessage()->jsonSerialize()['android']['notification']['channel_id'];

    expect($channel(false))->toBe('silent')
        ->and($channel(true))->toBe('account');

    config(['push.android_silent_channel' => 'quiet']);

    expect($channel(false))->toBe('quiet');
});

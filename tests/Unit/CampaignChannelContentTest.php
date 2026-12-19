<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;

it('keeps only the selected channels content', function (): void {
    $pruned = CampaignChannelEnum::pruneContent(
        [
            'mail' => ['subject' => 'Hello', 'html' => '<p>Hi</p>'],
            'fcm' => ['subject' => 'ignored'],
        ],
        [CampaignChannelEnum::Mail],
    );

    expect($pruned)->toBe(['mail' => ['subject' => 'Hello', 'html' => '<p>Hi</p>']]);
});

it('drops a deselected channels leftover content', function (): void {
    // The compose page keeps every channel's fields mounted, so unticking email
    // must not leave its subject behind to be stored and validated.
    $pruned = CampaignChannelEnum::pruneContent(
        ['mail' => ['subject' => 'Leftover', 'html' => '<p>Old</p>']],
        [CampaignChannelEnum::Fcm],
    );

    expect($pruned)->toBe([]);
});

it('drops keys a channel does not declare', function (): void {
    $pruned = CampaignChannelEnum::pruneContent(
        ['mail' => ['subject' => 'Hello', 'html' => '<p>Hi</p>', 'smuggled' => 'x']],
        [CampaignChannelEnum::Mail],
    );

    expect($pruned['mail'])->not->toHaveKey('smuggled');
});

it('omits a channel whose content is entirely empty', function (): void {
    $pruned = CampaignChannelEnum::pruneContent(
        ['mail' => ['subject' => '', 'html' => null]],
        [CampaignChannelEnum::Mail],
    );

    expect($pruned)->toBe([]);
});

it('omits push, which renders from the shared message alone', function (): void {
    $pruned = CampaignChannelEnum::pruneContent([], [CampaignChannelEnum::Fcm]);

    expect($pruned)->toBe([]);
});

it('maps values to cases and skips unknown ones', function (): void {
    // A channel removed after a campaign was composed must not fatal the send.
    expect(CampaignChannelEnum::fromValues(['mail', 'carrier-pigeon', 'fcm']))
        ->toBe([CampaignChannelEnum::Mail, CampaignChannelEnum::Fcm]);
});

it('never lets security be opted out of', function (): void {
    expect(App\Enums\NotificationCategoryEnum::Security->isOptOutable())->toBeFalse()
        ->and(App\Enums\NotificationCategoryEnum::Marketing->isOptOutable())->toBeTrue()
        ->and(App\Enums\NotificationCategoryEnum::Account->isOptOutable())->toBeTrue();
});

<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Enums\NotificationCategoryEnum;
use App\Models\NotificationCampaign;
use App\Support\Fcm\PushMessage;

it('alerts with sound by default', function (): void {
    $message = new PushMessage(title: 'T', body: 'B');

    expect($message->toDataPayload()['sound'])->toBe('1');
});

it('sends sound as a string, since every FCM data value is one', function (): void {
    // Casting false would give "", which the payload filter drops — silently
    // turning the option back on in the service worker.
    $payload = new PushMessage(title: 'T', body: 'B', sound: false)->toDataPayload();

    expect($payload)->toHaveKey('sound')
        ->and($payload['sound'])->toBe('0')
        ->and($payload['sound'])->toBeString();
});

it('tags each campaign distinctly so one cannot silently replace another', function (): void {
    // A shared tag makes the OS swap the previous notification out without
    // alerting, which is why no sound was reaching anyone.
    $first = NotificationCampaign::factory()->create();
    $second = NotificationCampaign::factory()->create();

    expect(PushMessage::fromCampaign($first)->toDataPayload()['tag'])
        ->not->toBe(PushMessage::fromCampaign($second)->toDataPayload()['tag']);
});

it('reads the sound option off the campaign push content', function (): void {
    $campaign = NotificationCampaign::factory()->create([
        'content' => ['fcm' => ['sound' => false]],
    ]);

    expect(PushMessage::fromCampaign($campaign)->sound)->toBeFalse()
        ->and(PushMessage::fromCampaign($campaign)->toDataPayload()['sound'])->toBe('0');
});

it('defaults to sound on when the campaign stores no push content', function (): void {
    $campaign = NotificationCampaign::factory()->create(['content' => []]);

    expect(PushMessage::fromCampaign($campaign)->sound)->toBeTrue();
});

it('keeps the sound option when pruning push content', function (): void {
    // `false` is a real choice, not an absent value: pruning it would restore
    // the default and re-enable the sound the operator just turned off.
    $pruned = CampaignChannelEnum::pruneContent(
        ['fcm' => ['sound' => false]],
        [CampaignChannelEnum::Fcm],
    );

    expect($pruned)->toBe(['fcm' => ['sound' => false]]);
});

it('lets an operator override the tag through custom data', function (): void {
    $campaign = NotificationCampaign::factory()->create([
        'content' => ['fcm' => ['data' => ['tag' => 'daily-digest']]],
    ]);

    // A deliberate tag wins, so a series of campaigns can still collapse into one notification.
    expect(PushMessage::fromCampaign($campaign)->toDataPayload()['tag'])
        ->toBe('daily-digest');
});

it('carries the category from the campaign category', function (): void {
    $campaign = NotificationCampaign::factory()->create(['category' => NotificationCategoryEnum::Account]);

    expect(PushMessage::fromCampaign($campaign)->category)->toBe(NotificationCategoryEnum::Account);
});

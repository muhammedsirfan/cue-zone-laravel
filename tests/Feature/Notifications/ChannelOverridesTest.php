<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Models\NotificationCampaign;
use App\Notifications\CampaignInApp;
use App\Support\Fcm\PushMessage;

/** A campaign whose shared message is distinctive enough to spot. */
function sharedCampaign(array $content = []): NotificationCampaign
{
    return NotificationCampaign::factory()->create([
        'title' => 'Shared title',
        'body' => 'Shared body',
        'content' => $content,
    ]);
}

it('inherits the shared message when a channel overrides nothing', function (): void {
    $campaign = sharedCampaign();

    // The common case: one message, sent everywhere, nothing retyped.
    foreach (CampaignChannelEnum::cases() as $channel) {
        expect($campaign->valueFor($channel, 'title'))->toBe('Shared title');
    }
});

it('prefers a channel override over the shared message', function (): void {
    $campaign = sharedCampaign(['fcm' => ['title' => 'Short push title']]);

    expect($campaign->valueFor(CampaignChannelEnum::Fcm, 'title'))->toBe('Short push title')
        // Only the channel that overrode it changes.
        ->and($campaign->valueFor(CampaignChannelEnum::Mail, 'title'))->toBe('Shared title');
});

it('treats an empty override as no override', function (): void {
    // A field the operator opened and left blank must not blank the message.
    $campaign = sharedCampaign(['fcm' => ['title' => '', 'body' => null]]);

    expect($campaign->valueFor(CampaignChannelEnum::Fcm, 'title'))->toBe('Shared title')
        ->and($campaign->valueFor(CampaignChannelEnum::Fcm, 'body'))->toBe('Shared body');
});

it('falls an email subject back to the campaign title', function (): void {
    $campaign = sharedCampaign();

    expect($campaign->valueFor(CampaignChannelEnum::Mail, 'subject'))->toBe('Shared title');
});

it('treats a link as channel-specific, with nothing shared to inherit', function (): void {
    $campaign = sharedCampaign(['fcm' => ['action_url' => 'https://example.com/push']]);

    // A push deep link and an email CTA are rarely the same URL, so each channel
    // carries its own rather than inheriting one.
    expect($campaign->valueFor(CampaignChannelEnum::Fcm, 'action_url'))
        ->toBe('https://example.com/push')
        ->and($campaign->valueFor(CampaignChannelEnum::Mail, 'action_url'))->toBeNull()
        ->and($campaign->valueFor(CampaignChannelEnum::Database, 'link'))->toBeNull();
});

it('returns null for a channel-specific field with nothing to inherit', function (): void {
    expect(sharedCampaign()->valueFor(CampaignChannelEnum::Mail, 'html'))->toBeNull();
});

it('builds the push payload from the resolved values', function (): void {
    $campaign = sharedCampaign([
        'fcm' => [
            'title' => 'Push title',
            'action_url' => 'https://example.com/push',
            'data' => ['order_id' => '12345'],
        ],
    ]);

    $payload = PushMessage::fromCampaign($campaign)->toDataPayload();

    expect($payload['title'])->toBe('Push title')
        ->and($payload['body'])->toBe('Shared body')
        ->and($payload['link'])->toBe('https://example.com/push')
        // The FCM data map is a push field now, not a shared column.
        ->and($payload['order_id'])->toBe('12345');
});

it('builds the in-app payload from the resolved values', function (): void {
    $campaign = sharedCampaign(['database' => ['body' => 'Shorter for the bell']]);

    $data = new CampaignInApp($campaign)->toArray(new stdClass);

    expect($data['title'])->toBe('Shared title')
        ->and($data['body'])->toBe('Shorter for the bell');
});

it('keeps each channel\'s overrides separate when pruning', function (): void {
    $pruned = CampaignChannelEnum::pruneContent(
        [
            'fcm' => ['title' => 'Push', 'sound' => false],
            'mail' => ['subject' => 'Mail', 'html' => '<p>hi</p>'],
            'database' => ['title' => 'Bell'],
        ],
        [CampaignChannelEnum::Fcm, CampaignChannelEnum::Mail],
    );

    expect($pruned)->toHaveKeys(['fcm', 'mail'])
        // Deselected, so its leftovers must not be stored.
        ->and($pruned)->not->toHaveKey('database')
        ->and($pruned['fcm']['sound'])->toBeFalse();
});

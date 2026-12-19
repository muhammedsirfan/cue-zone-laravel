<?php

declare(strict_types=1);

use App\Enums\CampaignChannelEnum;
use App\Models\NotificationCampaign;
use App\Support\Fcm\PushMessage;
use Illuminate\Support\Str;

// The campaign stores the canonical `disk:path` reference; FCM and the browser
// both need a URL. Shipping the reference rendered no image at all.

it('resolves the stored reference to a url', function (): void {
    // A real token folder: StoredFile::parse() requires a uuid segment and
    // returns null for anything else.
    $token = Str::uuid()->toString();
    $reference = "public:uploads/image/{$token}/photo.jpg";

    $campaign = NotificationCampaign::factory()->create([
        'channels' => [CampaignChannelEnum::Fcm->value],
        'content' => [CampaignChannelEnum::Fcm->value => ['image' => $reference]],
    ]);

    $message = PushMessage::fromCampaign($campaign, CampaignChannelEnum::Fcm);

    expect($message->image)->not->toBe($reference);
    expect((string) $message->image)->toStartWith('http');
    expect(str_contains((string) $message->image, "uploads/image/{$token}/photo.jpg"))->toBeTrue();
});

it('leaves a campaign with no image alone', function (): void {
    $campaign = NotificationCampaign::factory()->create([
        'channels' => [CampaignChannelEnum::Fcm->value],
        'content' => [],
    ]);

    expect(PushMessage::fromCampaign($campaign, CampaignChannelEnum::Fcm)->image)->toBeNull();
});

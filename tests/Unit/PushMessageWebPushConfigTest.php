<?php

declare(strict_types=1);

use App\Support\Fcm\PushMessage;

/**
 * @return array<string, mixed>
 */
function webPushBlock(?string $actionUrl): array
{
    $payload = new PushMessage(
        title: 'Test',
        body: 'Hai',
        actionUrl: $actionUrl,
    )->toCloudMessage()->jsonSerialize();

    return $payload['webpush'] ?? [];
}

it('omits fcm_options when the campaign has no action url', function (): void {
    // An empty array encodes as a JSON list, which FCM rejects outright with
    // "Proto field is not repeating, cannot start list", failing every device.
    expect(webPushBlock(null))->not->toHaveKey('fcm_options');
});

it('omits fcm_options when the action url is an empty string', function (): void {
    expect(webPushBlock(''))->not->toHaveKey('fcm_options');
});

it('encodes fcm_options as a json object when an action url is set', function (): void {
    $webpush = webPushBlock('https://example.com/orders/1');

    expect($webpush['fcm_options'])->toBe(['link' => 'https://example.com/orders/1'])
        ->and(json_encode($webpush['fcm_options']))->toBe('{"link":"https:\/\/example.com\/orders\/1"}');
});

it('always sends the webpush headers', function (): void {
    expect(webPushBlock(null)['headers'])->toBe([
        'Urgency' => 'high',
        'TTL' => '86400',
    ]);
});

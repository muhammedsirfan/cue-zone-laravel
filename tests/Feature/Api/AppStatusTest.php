<?php

declare(strict_types=1);

use function Pest\Laravel\getJson;

it('returns the documented shape from config, without authentication', function (): void {
    config([
        'mobile.maintenance' => ['active' => true, 'message' => 'Back at noon'],
        'mobile.platforms' => [
            'android' => ['min_version' => '1.2.0', 'latest_version' => '1.4.0', 'store_url' => 'https://play.google.com/store/apps/details?id=x'],
            'ios' => ['min_version' => '1.2.0', 'latest_version' => '1.3.0', 'store_url' => 'https://apps.apple.com/app/id1'],
        ],
        'mobile.features' => 'new_home:true,beta_chat:false,dark_mode',
    ]);

    getJson('/api/v1/app/status')
        ->assertOk()
        ->assertExactJson(['data' => [
            'maintenance' => ['active' => true, 'message' => 'Back at noon'],
            'platforms' => [
                'android' => ['min_version' => '1.2.0', 'latest_version' => '1.4.0', 'store_url' => 'https://play.google.com/store/apps/details?id=x'],
                'ios' => ['min_version' => '1.2.0', 'latest_version' => '1.3.0', 'store_url' => 'https://apps.apple.com/app/id1'],
            ],
            'features' => ['new_home' => true, 'beta_chat' => false, 'dark_mode' => true],
        ]]);
});

it('is calm by default: no maintenance, no versions, no flags', function (): void {
    $response = getJson('/api/v1/app/status')
        ->assertOk()
        ->assertJsonPath('data.maintenance.active', false)
        ->assertJsonPath('data.maintenance.message', null)
        ->assertJsonPath('data.platforms.android.min_version', null)
        ->assertJsonPath('data.platforms.ios.store_url', null);

    // An empty PHP array would encode as `[]`; the client expects an object.
    expect($response->getContent())->toContain('"features":{}');
});

it('ignores blank entries in the feature list', function (): void {
    config(['mobile.features' => ' , a:true,, b:0 ']);

    getJson('/api/v1/app/status')->assertJsonPath('data.features', ['a' => true, 'b' => false]);
});

it('ignores any credentials sent along', function (): void {
    getJson('/api/v1/app/status', ['Authorization' => 'Bearer not-a-real-token'])->assertOk();
});

it('exposes nothing beyond the documented keys', function (): void {
    $data = getJson('/api/v1/app/status')->json('data');

    expect(array_keys($data))->toBe(['maintenance', 'platforms', 'features']);
});

it('is throttled to sixty a minute', function (): void {
    foreach (range(1, 60) as $ignored) {
        getJson('/api/v1/app/status')->assertOk();
    }

    getJson('/api/v1/app/status')->assertStatus(429);
});

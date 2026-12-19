<?php

declare(strict_types=1);

use App\Models\Draft;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Privacy\UserDataExporter;
use App\Support\Privacy\UserEraser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// An access response is the one place where "we exported everything" and
// "we exported a credential" are one mistake apart.

it('includes a section for every registered source', function (): void {
    $user = User::factory()->create();

    $export = app(UserDataExporter::class)->toArray($user);

    expect($export)->toHaveKeys(['format_version', 'generated_at', 'subject', 'data'])
        ->and($export['data'])->toHaveKeys([
            'user_devices', 'user_notification_preferences', 'notifications', 'api_tokens', 'sessions', 'drafts',
        ]);
});

it('exports and erases the chosen language', function (): void {
    $user = User::factory()->withLocale('ar')->create();

    expect(app(UserDataExporter::class)->toArray($user)['subject']['locale'])->toBe('ar');

    app(UserEraser::class)->erase($user);

    expect($user->refresh()->locale)->toBeNull();
});

it('includes a user\'s own saved drafts', function (): void {
    $user = User::factory()->create();
    Draft::factory()->create(['user_id' => $user->id, 'form_key' => 'products.create', 'payload' => ['name' => 'Half-typed product']]);
    Draft::factory()->create(['user_id' => User::factory()->create()->id, 'form_key' => 'products.create', 'payload' => ['name' => 'Someone elses product']]);

    $json = json_encode(app(UserDataExporter::class)->toArray($user));

    expect($json)->toContain('Half-typed product')
        ->not->toContain('Someone elses product');
});

it('never exports a device token or a session payload', function (): void {
    $user = User::factory()->create();
    $device = UserDevice::factory()->create(['user_id' => $user->id]);

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('secret-session-state'),
        'last_activity' => now()->timestamp,
    ]);

    // Asserted against the raw JSON, not the parsed array: a secret nested
    // somewhere unexpected would still show up here.
    $json = json_encode(app(UserDataExporter::class)->toArray($user));

    expect($json)->not->toContain($device->token)
        ->not->toContain($device->token_hash)
        ->not->toContain(base64_encode('secret-session-state'))
        ->and($json)->toContain('203.0.113.9');
});

it('never includes another users rows', function (): void {
    $subject = User::factory()->create();
    $other = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $other->id, 'device_name' => 'Other Person Laptop']);

    $json = json_encode(app(UserDataExporter::class)->toArray($subject));

    expect($json)->not->toContain('Other Person Laptop');
});

it('streams the export as a private attachment', function (): void {
    $response = app(UserDataExporter::class)->stream(User::factory()->create());

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment; filename=')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

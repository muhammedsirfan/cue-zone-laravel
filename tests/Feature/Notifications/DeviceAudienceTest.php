<?php

declare(strict_types=1);

use App\Enums\DevicePlatformEnum;
use App\Enums\FoundationPanel;
use App\Enums\StatusEnum;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\Fcm\DeviceAudience;

it('reaches every pushable device when no filters are given', function (): void {
    UserDevice::factory()->count(3)->create();
    UserDevice::factory()->muted()->create();

    expect(DeviceAudience::fromArray([])->deviceCount())->toBe(3);
});

it('counts devices and distinct users separately', function (): void {
    $user = User::factory()->create();
    UserDevice::factory()->count(3)->create(['user_id' => $user->id]);

    $audience = DeviceAudience::fromArray([]);

    expect($audience->deviceCount())->toBe(3)
        ->and($audience->userCount())->toBe(1);
});

it('filters by platform', function (): void {
    UserDevice::factory()->web()->count(2)->create();
    UserDevice::factory()->android()->create();

    expect(DeviceAudience::fromArray(['platforms' => [DevicePlatformEnum::Android->value]])->deviceCount())->toBe(1)
        ->and(DeviceAudience::fromArray(['platforms' => ['web', 'android']])->deviceCount())->toBe(3);
});

it('filters by app version', function (): void {
    UserDevice::factory()->create(['app_version' => '1.0.0']);
    UserDevice::factory()->count(2)->create(['app_version' => '2.0.0']);

    expect(DeviceAudience::fromArray(['app_versions' => ['2.0.0']])->deviceCount())->toBe(2);
});

it('filters by last active date', function (): void {
    UserDevice::factory()->create(['last_used_at' => now()->subDays(2)]);
    UserDevice::factory()->create(['last_used_at' => now()->subMonths(6)]);

    expect(DeviceAudience::fromArray(['active_since' => now()->subWeek()->toDateString()])->deviceCount())->toBe(1);
});

it('reads the last active date in the zone it was picked in', function (): void {
    $this->travelTo(Carbon\CarbonImmutable::parse('2026-10-20 12:00', 'UTC'));
    // 01:00 IST on the 20th is still the 19th in UTC.
    UserDevice::factory()->create(['last_used_at' => Carbon\CarbonImmutable::parse('2026-10-19 19:30', 'UTC')]);

    expect(DeviceAudience::fromArray(['active_since' => '2026-10-20', 'timezone' => 'Asia/Kolkata'])->deviceCount())->toBe(1)
        ->and(DeviceAudience::fromArray(['active_since' => '2026-10-20', 'timezone' => 'UTC'])->deviceCount())->toBe(0);
});

it('filters by user status', function (): void {
    $active = User::factory()->create(['status' => StatusEnum::Enabled->value]);
    $inactive = User::factory()->create(['status' => StatusEnum::Disabled->value]);
    UserDevice::factory()->create(['user_id' => $active->id]);
    UserDevice::factory()->create(['user_id' => $inactive->id]);

    expect(DeviceAudience::fromArray(['user_status' => [StatusEnum::Enabled->value]])->deviceCount())->toBe(1);
});

it('filters by name or email search', function (): void {
    $match = User::factory()->create(['name' => 'Acme Operator', 'email' => 'ops@acme.test']);
    $other = User::factory()->create(['name' => 'Someone Else', 'email' => 'else@other.test']);
    UserDevice::factory()->create(['user_id' => $match->id]);
    UserDevice::factory()->create(['user_id' => $other->id]);

    expect(DeviceAudience::fromArray(['search' => 'acme'])->deviceCount())->toBe(1);
});

it('filters by registration date range', function (): void {
    $old = User::factory()->create(['created_at' => now()->subYear()]);
    $new = User::factory()->create(['created_at' => now()->subDay()]);
    UserDevice::factory()->create(['user_id' => $old->id]);
    UserDevice::factory()->create(['user_id' => $new->id]);

    expect(DeviceAudience::fromArray(['registered_from' => now()->subWeek()->toDateString()])->deviceCount())->toBe(1);
});

it('filters by role', function (): void {
    $role = makePanelRole('editor', FoundationPanel::Admin);
    $member = User::factory()->create();
    $member->assignRole($role);

    UserDevice::factory()->create(['user_id' => $member->id]);
    UserDevice::factory()->create(['user_id' => User::factory()->create()->id]);

    expect(DeviceAudience::fromArray(['roles' => ['editor']])->deviceCount())->toBe(1);
});

it('treats an explicit user list as exact, ignoring demographic filters', function (): void {
    $chosen = User::factory()->create(['name' => 'Chosen']);
    $other = User::factory()->create(['name' => 'Other']);
    UserDevice::factory()->create(['user_id' => $chosen->id]);
    UserDevice::factory()->create(['user_id' => $other->id]);

    $audience = DeviceAudience::fromArray([
        'user_uuids' => [$chosen->uuid],
        'search' => 'Other',
        'roles' => ['nonexistent-role'],
    ]);

    expect($audience->deviceCount())->toBe(1)
        ->and($audience->userCount())->toBe(1);
});

it('streams tokens lazily', function (): void {
    UserDevice::factory()->count(5)->create();

    $tokens = DeviceAudience::fromArray([])->tokens();

    expect($tokens)->toBeInstanceOf(Illuminate\Support\LazyCollection::class)
        ->and($tokens->count())->toBe(5)
        ->and($tokens->first())->toBeString();
});

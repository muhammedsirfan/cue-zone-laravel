<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\UserDevice;

// Tier one runs unattended, so the thing to prove is that it stops where it is
// supposed to: telemetry goes, the identity record does not.

it('purges a deleted users telemetry but leaves their identity alone', function (): void {
    $user = User::factory()->create(['name' => 'Sam Okafor']);
    UserDevice::factory()->create(['user_id' => $user->id]);
    $user->delete();
    $user->forceFill(['deleted_at' => now()->subDays(120)])->saveQuietly();

    $this->artisan('app:purge-stale-users', ['--days' => 90])->assertSuccessful();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(0);

    // Still named: a name may be under a retention obligation the scheduler has
    // no way to evaluate, so only `app:erase-user` touches it.
    $row = User::withTrashed()->find($user->id);
    expect($row->name)->toBe('Sam Okafor')->and($row->erased_at)->toBeNull();
});

it('leaves a recently deleted user inside the window untouched', function (): void {
    $user = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $user->id]);
    $user->delete();

    $this->artisan('app:purge-stale-users', ['--days' => 90])->assertSuccessful();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('never touches a user who is only disabled', function (): void {
    // Deactivation is reversible and routine — leave, suspension, seasonal staff.
    // Purging on it would destroy the device registry of someone coming back.
    $user = User::factory()->create(['status' => 0, 'created_at' => now()->subYears(2)]);
    UserDevice::factory()->create(['user_id' => $user->id]);

    $this->artisan('app:purge-stale-users', ['--days' => 1])->assertSuccessful();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('is disabled by a zero window', function (): void {
    $user = User::factory()->create();
    UserDevice::factory()->create(['user_id' => $user->id]);
    $user->delete();
    $user->forceFill(['deleted_at' => now()->subYears(5)])->saveQuietly();

    $this->artisan('app:purge-stale-users', ['--days' => 0])->assertSuccessful();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('keeps opt-out records through the operational purge', function (): void {
    $user = User::factory()->create();

    App\Models\UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'channel' => 'mail',
        'category' => 'marketing',
        'opted_out_at' => now(),
    ]);

    $user->delete();
    $user->forceFill(['deleted_at' => now()->subDays(365)])->saveQuietly();

    $this->artisan('app:purge-stale-users', ['--days' => 90])->assertSuccessful();

    // A missing row reads as SUBSCRIBED, so purging these on the operational
    // clock would flip a withdrawn consent back on and destroy the timestamp
    // kept as proof of when it was withdrawn.
    expect(App\Models\UserNotificationPreference::query()->where('user_id', $user->id)->count())->toBe(1);
});

<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Models\Draft;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\UserNotificationPreference;
use App\Support\Privacy\UserEraser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Erasure is irreversible and runs in one transaction, so the things worth
// testing are: it removes what it claims, it leaves the referential integrity
// the audit trail depends on, and running it twice is safe.

/** A user with something in every operational table. */
function userWithData(array $attributes = []): User
{
    $user = User::factory()->create($attributes);

    UserDevice::factory()->create(['user_id' => $user->id]);

    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'channel' => 'mail',
        'category' => 'account',
        'opted_out_at' => now(),
    ]);

    Draft::factory()->create(['user_id' => $user->id]);

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'ip_address' => '203.0.113.9',
        'user_agent' => 'Mozilla/5.0',
        'payload' => base64_encode('session'),
        'last_activity' => now()->timestamp,
    ]);

    DB::table('password_reset_tokens')->insert([
        'email' => $user->email,
        'token' => Str::random(60),
        'created_at' => now(),
    ]);

    return $user;
}

it('anonymises the identity and clears every operational table', function (): void {
    $user = userWithData(['name' => 'Dana Reyes', 'email' => 'dana@example.com']);

    app(UserEraser::class)->erase($user);

    $user->refresh();

    expect($user->name)->toBe('Deleted user')
        ->and($user->email)->toBe("erased-{$user->uuid}@erased.invalid")
        ->and($user->status)->toBe(StatusEnum::Disabled->value)
        ->and($user->erased_at)->not->toBeNull()
        ->and($user->trashed())->toBeTrue();

    expect(UserDevice::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(UserNotificationPreference::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Draft::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', 'dana@example.com')->count())->toBe(0);
});

it('keeps the row so the audit trail and authored records stay intact', function (): void {
    $user = userWithData();
    $id = $user->id;
    $uuid = $user->uuid;

    app(UserEraser::class)->erase($user);

    $row = User::withTrashed()->find($id);

    // The uuid is the route key and carries no personal data; rotating it would
    // 404 every existing audit-trail link for no privacy gain.
    expect($row)->not->toBeNull()->and($row->uuid)->toBe($uuid);
});

it('frees the old address for re-use and stays unique across erasures', function (): void {
    $first = userWithData(['email' => 'shared@example.com']);

    app(UserEraser::class)->erase($first);

    // The same address can be issued again — which is the correct outcome, not a
    // side effect.
    $second = userWithData(['email' => 'shared@example.com']);

    app(UserEraser::class)->erase($second);

    expect(User::withTrashed()->whereNotNull('erased_at')->count())->toBe(2);
});

it('is idempotent', function (): void {
    $user = userWithData();

    app(UserEraser::class)->erase($user);
    $second = app(UserEraser::class)->erase($user->refresh());

    expect($second->alreadyErased)->toBeTrue();
});

it('no longer authenticates with the old password', function (): void {
    $user = userWithData(['password' => bcrypt('correct-horse')]);

    app(UserEraser::class)->erase($user);

    expect(Hash::check('correct-horse', $user->refresh()->password))->toBeFalse();
});

it('reports what it removed without naming the person', function (): void {
    $user = userWithData(['name' => 'Dana Reyes', 'email' => 'dana@example.com']);

    $report = app(UserEraser::class)->erase($user);

    expect(json_encode($report->toArray()))
        ->not->toContain('Dana Reyes')
        ->not->toContain('dana@example.com')
        ->and($report->total())->toBeGreaterThan(0);
});

it('changes nothing on a dry run', function (): void {
    $user = userWithData(['name' => 'Dana Reyes']);

    $report = app(UserEraser::class)->erase($user, dryRun: true);

    expect($report->dryRun)->toBeTrue()
        ->and($user->refresh()->name)->toBe('Dana Reyes')
        ->and($user->erased_at)->toBeNull()
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(Draft::query()->where('user_id', $user->id)->count())->toBe(1);
});

it('leaves the database untouched when a source throws midway', function (): void {
    $user = userWithData(['name' => 'Dana Reyes']);

    // A project source that fails after the foundation ones have already run.
    config()->set('privacy.sources', [
        ...config('privacy.sources'),
        ThrowingSource::class,
    ]);

    expect(fn () => app(UserEraser::class)->erase($user))->toThrow(RuntimeException::class);

    $user->refresh();

    // The whole erasure rolls back together — no half-erased account.
    expect($user->name)->toBe('Dana Reyes')
        ->and($user->erased_at)->toBeNull()
        ->and(UserDevice::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(1);
});

final class ThrowingSource implements App\Contracts\ErasesPersonalData
{
    public static function personalDataLabel(): string
    {
        return 'throwing';
    }

    public static function erasureTier(): App\Enums\ErasureTier
    {
        return App\Enums\ErasureTier::Identity;
    }

    public static function countPersonalData(App\Contracts\PersonalDataSubject $subject): int
    {
        return 0;
    }

    public static function erasePersonalData(App\Contracts\PersonalDataSubject $subject): int
    {
        throw new RuntimeException('Project source failed.');
    }
}

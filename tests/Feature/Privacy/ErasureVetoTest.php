<?php

declare(strict_types=1);

use App\Contracts\ErasesPersonalData;
use App\Contracts\PersonalDataSubject;
use App\Contracts\PurgesExternalState;
use App\Contracts\RefusesErasure;
use App\Enums\ErasureTier;
use App\Models\User;
use App\Support\Privacy\ErasureRefusal;
use App\Support\Privacy\UserEraser;
use Illuminate\Database\Eloquent\Model;

/** A stand-in for a project table that holds a duty the person still owes or is owed. */
final class VetoUserSource implements ErasesPersonalData, PurgesExternalState, RefusesErasure
{
    public static bool $refuse = true;

    public static int $purged = 0;

    public static int $erased = 0;

    public static function personalDataLabel(): string
    {
        return 'veto_source';
    }

    public static function erasureTier(): ErasureTier
    {
        return ErasureTier::Identity;
    }

    public static function countPersonalData(PersonalDataSubject $subject): int
    {
        return 1;
    }

    public static function erasePersonalData(PersonalDataSubject $subject): int
    {
        self::$erased++;

        return 1;
    }

    public static function purgeExternalState(PersonalDataSubject $subject): int
    {
        self::$purged++;

        return 1;
    }

    public static function erasureRefusal(Model $subject): ?ErasureRefusal
    {
        return self::$refuse ? new ErasureRefusal('open_invoices', 'Unpaid invoices.') : null;
    }
}

beforeEach(function (): void {
    VetoUserSource::$refuse = true;
    VetoUserSource::$purged = 0;
    VetoUserSource::$erased = 0;

    config()->set('privacy.sources', [...config('privacy.sources'), VetoUserSource::class]);
});

it('stops the erasure before any external state is purged', function (): void {
    $user = User::factory()->create(['name' => 'Sam Okafor']);

    $report = app(UserEraser::class)->erase($user);

    expect($report->isRefused())->toBeTrue()
        ->and($report->refusals[0]->code)->toBe('open_invoices')
        ->and(VetoUserSource::$purged)->toBe(0)
        ->and(VetoUserSource::$erased)->toBe(0)
        ->and($user->refresh()->erased_at)->toBeNull()
        ->and($user->name)->toBe('Sam Okafor');
});

it('reports the refusal in a dry run', function (): void {
    $user = User::factory()->create();

    $report = app(UserEraser::class)->erase($user, null, true);

    expect($report->isRefused())->toBeTrue()
        ->and($report->dryRun)->toBeTrue()
        ->and($report->refusals[0]->message)->toBe('Unpaid invoices.');
});

it('erases as before when no source refuses', function (): void {
    VetoUserSource::$refuse = false;
    $user = User::factory()->create();

    $report = app(UserEraser::class)->erase($user);

    expect($report->isRefused())->toBeFalse()
        ->and(VetoUserSource::$purged)->toBe(1)
        ->and(VetoUserSource::$erased)->toBe(1)
        ->and(User::withTrashed()->find($user->id)->erased_at)->not->toBeNull();
});

it('prints the refusal and fails from app:erase-user', function (): void {
    $user = User::factory()->create();

    $this->artisan('app:erase-user', ['user' => $user->email, '--force' => true])
        ->expectsOutputToContain('Refused [open_invoices]: Unpaid invoices.')
        ->assertFailed();

    expect($user->refresh()->erased_at)->toBeNull()
        ->and(VetoUserSource::$purged)->toBe(0);
});

it('prints the refusal and fails from a dry run too', function (): void {
    $user = User::factory()->create();

    $this->artisan('app:erase-user', ['user' => $user->email, '--dry-run' => true])
        ->expectsOutputToContain('open_invoices')
        ->assertFailed();
});

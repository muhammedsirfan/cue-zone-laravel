<?php

declare(strict_types=1);

use App\Enums\StatusEnum;
use App\Models\User;
use Illuminate\Support\Str;
use OwenIt\Auditing\Models\Audit;

beforeEach(function (): void {
    // Tests run in the console, where auditing is disabled by default.
    config(['audit.console' => true, 'audit.enabled' => true]);
});

it('records an audit when an auditable model is created', function (): void {
    $subject = User::factory()->create(['name' => 'Audited Bottle']);

    $audit = Audit::query()->latest('id')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->event)->toBe('created')
        ->and($audit->auditable_type)->toBe($subject::class)
        ->and($audit->auditable_id)->toBe($subject->id)
        ->and($audit->new_values['name'])->toBe('Audited Bottle');
});

it('records an audit with old and new values when a model is updated', function (): void {
    $subject = User::factory()->create(['name' => 'Before']);

    $subject->update(['name' => 'After']);

    $audit = Audit::query()->where('event', 'updated')->latest('id')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->old_values['name'])->toBe('Before')
        ->and($audit->new_values['name'])->toBe('After');
});

it('does not record audits when auditing is disabled', function (): void {
    config(['audit.enabled' => false]);

    User::factory()->create(['name' => 'Silent Bottle']);

    expect(Audit::query()->count())->toBe(0);
});

it('never writes the password hash or remember token into the audit trail', function (): void {
    $user = User::query()->create([
        'name' => 'Audited User',
        'email' => 'audited@example.test',
        'password' => 'initial-password',
        'status' => StatusEnum::Enabled->value,
    ]);

    $user->update(['password' => 'a-brand-new-password']);
    $user->forceFill(['remember_token' => Str::random(60)])->save();

    $payloads = Audit::query()
        ->where('auditable_type', User::class)
        ->get()
        ->flatMap(fn (Audit $audit): array => array_merge(
            array_keys($audit->old_values ?? []),
            array_keys($audit->new_values ?? []),
        ));

    // Both assertions below hold on an EMPTY collection, so the set has to be
    // shown non-empty first — otherwise auditing silently breaking would read as
    // "no secrets were written".
    expect($payloads)->not->toBeEmpty()
        ->and($payloads)->not->toContain('password')
        ->and($payloads)->not->toContain('remember_token');
});

it('still records the non-secret columns of a user change', function (): void {
    $user = User::query()->create([
        'name' => 'Before',
        'email' => 'trail@example.test',
        'password' => 'initial-password',
        'status' => StatusEnum::Enabled->value,
    ]);

    $user->update(['name' => 'After']);

    $audit = Audit::query()->where('auditable_type', User::class)->where('event', 'updated')->latest('id')->first();

    expect($audit)->not->toBeNull()
        ->and($audit->old_values['name'])->toBe('Before')
        ->and($audit->new_values['name'])->toBe('After');
});

<?php

declare(strict_types=1);

use App\Models\User;
use OwenIt\Auditing\Models\Audit;

// Failed attempts are kept for a year under the `security` tag. When the address
// belongs to nobody, that year of retention would otherwise cover a person who is
// not our Data Principal at all.

it('never stores the raw address of an attempt against an unknown account', function (): void {
    $this->post(route('login.store'), [
        'email' => 'stranger@example.com',
        'password' => 'wrong-password',
    ]);

    $audit = Audit::query()->where('event', 'auth.failed')->sole();

    expect(json_encode($audit->new_values))->not->toContain('stranger@example.com')
        ->and($audit->new_values)->toHaveKeys(['email_hash', 'email_domain'])
        ->and($audit->new_values['email_domain'])->toBe('example.com');
});

it('produces a stable fingerprint so repeat attempts still correlate', function (): void {
    foreach (range(1, 2) as $ignored) {
        $this->post(route('login.store'), [
            'email' => 'stranger@example.com',
            'password' => 'wrong-password',
        ]);
    }

    $hashes = Audit::query()->where('event', 'auth.failed')->get()
        ->map(fn (Audit $audit): string => $audit->new_values['email_hash']);

    expect($hashes)->toHaveCount(2)->and($hashes->unique())->toHaveCount(1);
});

it('still records the address when the account is a real user', function (): void {
    $user = User::factory()->create(['email' => 'staff@example.com']);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $audit = Audit::query()->where('event', 'auth.failed')->sole();

    expect($audit->new_values)->toBe(['email' => 'staff@example.com']);
});

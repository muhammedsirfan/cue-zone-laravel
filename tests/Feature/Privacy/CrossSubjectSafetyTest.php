<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Privacy\UserEraser;
use OwenIt\Auditing\Models\Audit;

it('does not delete a live colleagues brute-force evidence', function (): void {
    $bob = User::factory()->create(['email' => 'bob@example.com']);

    // An admin typos Bob's address, then corrects it. Both halves are audited.
    $bob->update(['email' => 'carol@example.com']);
    $bob->update(['email' => 'bob@example.com']);

    // Carol joins later with that address — it is hers, and was never Bob's.
    User::factory()->create(['email' => 'carol@example.com']);

    // Carol is under attack; these rows are HER security evidence.
    foreach (range(1, 3) as $ignored) {
        $this->post(route('login.store'), ['email' => 'carol@example.com', 'password' => 'wrong']);
    }

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(3);

    app(UserEraser::class)->erase($bob->refresh());

    expect(Audit::query()->where('event', 'auth.failed')->count())->toBe(3);
});

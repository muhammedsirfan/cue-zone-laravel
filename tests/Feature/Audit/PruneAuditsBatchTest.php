<?php

declare(strict_types=1);

use App\Models\User;
use OwenIt\Auditing\Models\Audit;

it('deletes stale audits across multiple batches and keeps newer ones', function (): void {
    config(['audit.retention.days' => 90, 'audit.retention.security_days' => 365]);

    $user = User::factory()->create();
    $stale = now()->subDays(120);

    $rows = [];

    for ($i = 0; $i < 5005; $i++) {
        $rows[] = [
            'event' => 'updated',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'old_values' => '[]',
            'new_values' => '[]',
            'tags' => null,
            'created_at' => $stale,
            'updated_at' => $stale,
        ];
    }

    foreach (array_chunk($rows, 1000) as $chunk) {
        Audit::query()->insert($chunk);
    }

    $kept = Audit::query()->create([
        'event' => 'updated',
        'auditable_type' => User::class,
        'auditable_id' => $user->id,
        'old_values' => [],
        'new_values' => ['name' => 'x'],
        'tags' => null,
    ]);

    $this->artisan('audits:prune')->assertSuccessful();

    expect(Audit::query()->where('created_at', '<', now()->subDays(90))->where('tags', null)->count())->toBe(0)
        ->and(Audit::query()->find($kept->id))->not->toBeNull();
});

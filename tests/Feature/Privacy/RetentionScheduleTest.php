<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

// A schedule line is one of the easiest things to lose silently in a sync merge,
// and losing one means a table quietly stops being pruned.

/** The commands currently registered on the scheduler, by name. */
function scheduledCommands(): Collection
{
    return collect(app(Schedule::class)->events())
        ->map(fn (ScheduledEvent $event): string => $event->command ?? '');
}

function isScheduled(string $command): bool
{
    return scheduledCommands()->contains(fn (string $c): bool => str_contains($c, $command));
}

/** The three prunes gated behind `privacy.enabled`. */
const PRIVACY_GATED_COMMANDS = [
    'notifications:prune',
    'privacy:prune-exports',
    'app:purge-stale-users',
];

it('schedules every retention command that is not privacy policy', function (string $command): void {
    expect(isScheduled($command))->toBeTrue();
})->with([
    'audits:prune',
    'auth:clear-resets',
    'tokens:prune',
    'telescope:prune',
    'app:prune-temporary-files',
    'push:prune-devices',
    'queue:prune-failed',
    'queue:prune-batches',
]);

it('leaves the privacy prunes unscheduled while the module is dormant', function (string $command): void {
    expect(config('privacy.enabled'))->toBeFalse()
        ->and(isScheduled($command))->toBeFalse();
})->with(PRIVACY_GATED_COMMANDS);

// The schedule is built at boot, so flipping config() after the fact proves
// nothing — the application has to come back up with the flag already set.
it('schedules the privacy prunes once the module is enabled', function (): void {
    $previous = getenv('PRIVACY_ENABLED');

    putenv('PRIVACY_ENABLED=true');
    $_ENV['PRIVACY_ENABLED'] = 'true';
    $_SERVER['PRIVACY_ENABLED'] = 'true';

    try {
        $this->refreshApplication();

        expect(config('privacy.enabled'))->toBeTrue();

        foreach (PRIVACY_GATED_COMMANDS as $command) {
            expect(isScheduled($command))->toBeTrue();
        }
    } finally {
        if ($previous === false) {
            putenv('PRIVACY_ENABLED');
            unset($_ENV['PRIVACY_ENABLED'], $_SERVER['PRIVACY_ENABLED']);
        } else {
            putenv("PRIVACY_ENABLED={$previous}");
            $_ENV['PRIVACY_ENABLED'] = $previous;
            $_SERVER['PRIVACY_ENABLED'] = $previous;
        }

        $this->refreshApplication();
    }
});

describe('notifications:prune', function (): void {
    /** Seed a notification with an explicit age. */
    function seedNotification(User $user, int $daysOld): void
    {
        DatabaseNotification::query()->create([
            'id' => Str::uuid()->toString(),
            'type' => 'App\\Notifications\\Example',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => ['message' => 'Payroll updated'],
            'created_at' => now()->subDays($daysOld),
            'updated_at' => now()->subDays($daysOld),
        ]);
    }

    it('deletes notifications past the window and keeps the rest', function (): void {
        $user = User::factory()->create();
        seedNotification($user, 400);
        seedNotification($user, 10);

        $this->artisan('notifications:prune', ['--days' => 180])->assertSuccessful();

        expect(DatabaseNotification::query()->count())->toBe(1);
    });

    it('is disabled by a zero window', function (): void {
        $user = User::factory()->create();
        seedNotification($user, 400);

        $this->artisan('notifications:prune', ['--days' => 0])->assertSuccessful();

        expect(DatabaseNotification::query()->count())->toBe(1);
    });
});

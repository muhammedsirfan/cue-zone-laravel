<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Trims the in-app notification inbox to a retention window.
 *
 * Rows hold message bodies addressed to a named user, and nothing else removed
 * them — the inbox was the one notification record that grew without bound.
 *
 * One window regardless of read state: a year-old unread notification is noise,
 * not a backlog. Add a separate unread window if that ever stops being true.
 */
#[Description('Delete in-app notifications older than the configured retention window')]
#[Signature('notifications:prune {--days= : Retention window in days}')]
final class PruneNotifications extends Command
{
    /** Bounded so one catch-up run cannot hold a table-sized lock. */
    private const int CHUNK = 1000;

    public function handle(): int
    {
        $option = $this->option('days');

        // `--days=` with no value arrives as an empty string, which would cast to 0
        // and silently disable the prune rather than fall back to the configured window.
        $days = (int) ($option === null || $option === '' ? config('privacy.retention.notification_days', 180) : $option);

        if ($days <= 0) {
            $this->components->info('Notification pruning is disabled.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $pruned = 0;

        do {
            $deleted = DatabaseNotification::query()
                ->where('created_at', '<', $cutoff)
                ->limit(self::CHUNK)
                ->delete();

            $pruned += $deleted;
        } while ($deleted === self::CHUNK);

        $this->components->info("Pruned {$pruned} notification(s).");

        return self::SUCCESS;
    }
}

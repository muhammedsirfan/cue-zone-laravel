<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Privacy\UserEraser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Tier-one retention: drops the operational data of users who have been deleted.
 *
 * Keyed on soft-deletion, not on `status`. Disabling an account is reversible and
 * routine — leave, suspension, seasonal staff — so purging on it would destroy
 * the device registry of someone returning next week. Deletion is the deliberate,
 * one-way act.
 *
 * The identity tier is not run here: a name and an address may be under a
 * retention obligation this command has no way to evaluate.
 */
#[Description('Purge operational data belonging to deleted users')]
#[Signature('app:purge-stale-users
    {--days= : How long after deletion to purge}
    {--dry-run : Report what would be purged and stop}')]
final class PurgeStaleUsers extends Command
{
    public function handle(UserEraser $eraser): int
    {
        $option = $this->option('days');

        // `--days=` with no value arrives as an empty string, which would cast to 0
        // and silently disable the prune rather than fall back to the configured window.
        $days = (int) ($option === null || $option === '' ? config('privacy.retention.operational_days', 90) : $option);

        if ($days <= 0) {
            $this->components->info('Operational purging is disabled.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        $users = User::onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            // Already fully erased: there is nothing operational left, so re-running
            // every night is pure noise in the report.
            ->whereNull('erased_at')
            ->cursor();

        $purged = 0;
        $rows = 0;

        foreach ($users as $user) {
            $report = $eraser->purgeOperationalData($user, $dryRun);
            $rows += $report->total();
            $purged++;
        }

        $this->components->info($dryRun
            ? "Dry run: {$purged} user(s), {$rows} row(s) would be purged."
            : "Purged operational data for {$purged} user(s); {$rows} row(s) removed.");

        return self::SUCCESS;
    }
}

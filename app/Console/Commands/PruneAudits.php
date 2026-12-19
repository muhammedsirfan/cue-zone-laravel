<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Closure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OwenIt\Auditing\Models\Audit;

/**
 * Trims the audit table to a retention window.
 *
 * The trail is the longest-lived table in the app and the only one nothing else
 * cleans up, so without this it grows without bound. Security events (logins,
 * privilege grants, impersonation) are kept longer than routine model changes,
 * since they are what a later investigation actually needs.
 */
#[Description('Delete audit records older than the configured retention window')]
#[Signature('audits:prune
    {--days= : Retention window for routine model changes}
    {--security-days= : Retention window for security events}')]
final class PruneAudits extends Command
{
    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('audit.retention.days', 90));
        $securityDays = (int) ($this->option('security-days') ?? config('audit.retention.security_days', 365));

        if ($days <= 0 && $securityDays <= 0) {
            $this->components->info('Audit pruning is disabled.');

            return self::SUCCESS;
        }

        $routine = $days > 0
            ? $this->deleteInBatches(fn () => Audit::query()
                ->where('created_at', '<', now()->subDays($days))
                ->where(fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereNull('tags')->orWhere('tags', 'not like', '%security%')))
            : 0;

        $security = $securityDays > 0
            ? $this->deleteInBatches(fn () => Audit::query()
                ->where('created_at', '<', now()->subDays($securityDays))
                ->where('tags', 'like', '%security%'))
            : 0;

        $this->components->info("Pruned {$routine} routine and {$security} security audit record(s).");

        return self::SUCCESS;
    }

    private function deleteInBatches(Closure $query, int $batchSize = 5000): int
    {
        $deleted = 0;

        do {
            $count = $query()->limit($batchSize)->delete();
            $deleted += $count;
        } while ($count > 0);

        return $deleted;
    }
}

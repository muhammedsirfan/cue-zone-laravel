<?php

declare(strict_types=1);

use App\Support\Privacy\PersonalDataRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// `privacy:check` proves the LISTED sources are valid. Nothing proved the list
// was complete — so a new table carrying a user foreign key would escape both
// erasure and access requests with the suite green.

/**
 * Tables that hold a user reference but are deliberately not privacy sources.
 * Adding to this list is a decision; forgetting one should not be silent.
 */
const EXEMPT_TABLES = [
    // Framework/vendor tables handled elsewhere or by their own retention.
    'audits',                 // scrubbed in place by AuditScrubber, not deleted
    'jobs',                   // transient queue payloads
    'job_batches',
    'failed_jobs',            // pruned by queue:prune-failed
    'cache',
    'cache_locks',
    'migrations',
    'telescope_entries_tags', // cascades from telescope_entries
    // Pivot tables cleared by syncRoles()/syncPermissions() during erasure.
    'model_has_roles',
    'model_has_permissions',
    // Business records that merely reference a user; handled by dedicated sources.
    'notification_campaigns',
    'campaign_channel_deliveries',
];

it('registers every table that references a user', function (): void {
    skipUnlessPrivacyEnforced();

    $database = DB::connection()->getDatabaseName();

    $withUserColumn = collect(DB::select(
        'SELECT DISTINCT TABLE_NAME AS t FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = ? AND COLUMN_NAME IN (?, ?, ?, ?)',
        [$database, 'user_id', 'created_by', 'notifiable_id', 'tokenable_id'],
    ))->pluck('t')->reject(fn (string $t): bool => in_array($t, EXEMPT_TABLES, true));

    // The tables the registry actually reaches, named by their source labels.
    $covered = collect(PersonalDataRegistry::all())
        ->map(fn (string $source): string => Str::snake(class_basename($source)))
        ->all();

    $uncovered = $withUserColumn->reject(function (string $table) use ($covered): bool {
        foreach ($covered as $label) {
            if (Str::contains($label, Str::singular($table)) || Str::contains(Str::singular($table), $label)) {
                return true;
            }
        }

        return false;
    });

    expect($withUserColumn)->not->toBeEmpty()
        ->and($uncovered->all())->toBe([]);
});

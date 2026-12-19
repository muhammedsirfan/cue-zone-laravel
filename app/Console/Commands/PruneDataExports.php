<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\Finder;

/**
 * Deletes access responses left on disk by `app:export-user`.
 *
 * Each file is a complete copy of one person's data — name, address, every
 * session IP, every device fingerprint, every notification body — so leaving them
 * around gives that data a second home with no retention story of its own. The
 * export answers a request; once delivered it has no further purpose, and
 * regenerating one costs a single command.
 */
#[Description('Delete access-request exports older than the configured window')]
#[Signature('privacy:prune-exports {--days= : Retention window in days}')]
final class PruneDataExports extends Command
{
    public function handle(): int
    {
        $option = $this->option('days');

        // `--days=` with no value arrives as an empty string, which would cast to 0
        // and silently disable the prune rather than fall back to the configured window.
        $days = (int) ($option === null || $option === '' ? config('privacy.retention.export_days', 7) : $option);

        if ($days <= 0) {
            $this->components->info('Export pruning is disabled.');

            return self::SUCCESS;
        }

        $directory = (string) config('privacy.export_path', storage_path('app/exports'));

        if (! File::isDirectory($directory)) {
            $this->components->info('No exports to prune.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days)->getTimestamp();
        $pruned = 0;

        // Recursive and dotfile-aware: `--path=` accepts any location, and filing
        // responses per request (`exports/REQ-2024-001/response.json`) is the
        // obvious habit — a depth-0 scan would never reach them.
        //
        // Restricted to `.json`, because this deletes without asking and the
        // directory is not guaranteed to hold only exports.
        $files = Finder::create()
            ->files()
            ->in($directory)
            ->ignoreDotFiles(false)
            ->name('*.json')
            ->date('< @'.$cutoff);

        foreach ($files as $file) {
            File::delete($file->getPathname());
            $pruned++;
        }

        $this->components->info("Pruned {$pruned} export(s).");

        return self::SUCCESS;
    }
}

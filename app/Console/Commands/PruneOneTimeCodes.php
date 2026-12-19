<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OneTimeCode;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rows are kept for the send caps, whose longest window is the display day, so
 * two days leaves them out of reach of every cap before they go.
 */
#[Description('Delete one-time codes sent more than two days ago')]
#[Signature('otp:prune')]
final class PruneOneTimeCodes extends Command
{
    public function handle(): int
    {
        $deleted = OneTimeCode::query()->where('created_at', '<', now()->subDays(2))->delete();

        $this->info("{$deleted} one-time code(s) removed.");

        return self::SUCCESS;
    }
}

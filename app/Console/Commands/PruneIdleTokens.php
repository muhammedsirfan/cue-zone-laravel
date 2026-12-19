<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Identity\TokenLifetime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sanctum only refuses an expired token at request time; this removes the row.
 * Replaces `sanctum:prune-expired`, which knows nothing of idle expiry.
 */
#[Description('Delete API tokens past their lifetime (idle, capped or staff)')]
#[Signature('tokens:prune')]
final class PruneIdleTokens extends Command
{
    public function handle(): int
    {
        $deleted = TokenLifetime::prune();

        $this->info("{$deleted} token(s) removed.");

        return self::SUCCESS;
    }
}

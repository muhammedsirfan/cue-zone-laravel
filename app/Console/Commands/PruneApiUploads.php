<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ApiUpload;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Rows go one by one so the model's `deleted` hook removes each file. */
#[Description('Delete staged API uploads that expired unused')]
#[Signature('uploads:prune-api')]
final class PruneApiUploads extends Command
{
    public function handle(): int
    {
        $pruned = 0;

        ApiUpload::query()
            ->where('expires_at', '<', now())
            ->lazyById()
            ->each(function (ApiUpload $upload) use (&$pruned): void {
                $upload->delete();
                $pruned++;
            });

        $this->info("{$pruned} expired staged upload(s) removed.");

        return self::SUCCESS;
    }
}

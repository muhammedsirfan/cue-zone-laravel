<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UserDevice;
use App\Support\Notifications\TopicSubscriber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Removes devices whose registration token has gone stale.
 *
 * Keyed on `token_refreshed_at`, not `last_used_at`: the heartbeat bumps the
 * latter without touching the token, so a pinging client would look fresh while
 * its token quietly expired.
 */
#[Description('Delete push devices whose registration token has not been refreshed recently')]
#[Signature('push:prune-devices')]
final class PruneStaleDevices extends Command
{
    public function handle(TopicSubscriber $topics): int
    {
        $days = max(1, (int) config('push.stale_token_days', 60));
        $cutoff = now()->subDays($days);

        // A plain comparison, so the index on the column is usable: wrapping it
        // in COALESCE() is non-sargable and scans the whole table every night.
        // `register()` is the only insert path and always stamps the column, so
        // there is no null to coalesce away.
        $stale = UserDevice::query()->where('token_refreshed_at', '<', $cutoff);

        // Unsubscribe before deleting, as the device endpoint does. Dropping the
        // row alone leaves the token subscribed at Firebase, so every topic send
        // keeps addressing a device nobody owns.
        $stale->clone()
            ->whereNotNull('topics')
            ->where('topics', '!=', '[]')
            ->each(fn (UserDevice $device) => $topics->releaseDevice($device));

        $deleted = $stale->delete();

        $this->info("{$deleted} device(s) removed (token not refreshed in over {$days} days).");

        return self::SUCCESS;
    }
}

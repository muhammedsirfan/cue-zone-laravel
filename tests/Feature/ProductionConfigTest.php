<?php

declare(strict_types=1);

use App\Jobs\RunBackupJob;
use App\Jobs\SendNotificationCampaignJob;
use App\Models\NotificationCampaign;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 * Production-only wiring that nothing exercises locally: the long-queue routing
 * that keeps `retry_after` above the job timeouts, and the cache Redis
 * connection being addressable separately from the default one.
 */

it('routes long-running jobs to the long queue', function (): void {
    Queue::fake();

    RunBackupJob::dispatch(User::factory()->create());
    SendNotificationCampaignJob::dispatch(NotificationCampaign::factory()->create());

    Queue::assertPushedOn('long', RunBackupJob::class);
    Queue::assertPushedOn('long', SendNotificationCampaignJob::class);
});

it('leaves the connection alone when no long connection is configured', function (): void {
    config(['queue.long_connection' => null]);

    Queue::fake();

    RunBackupJob::dispatch(User::factory()->create());

    // Null means "the default connection", which is what keeps the sync driver
    // used by the test suite, and the local database queue, behaving as before.
    Queue::assertPushed(RunBackupJob::class, fn (RunBackupJob $job): bool => $job->connection === null);
});

it('sends long-running jobs to the long connection when one is configured', function (): void {
    config(['queue.long_connection' => 'redis-long']);

    Queue::fake();

    RunBackupJob::dispatch(User::factory()->create());

    Queue::assertPushed(RunBackupJob::class, fn (RunBackupJob $job): bool => $job->connection === 'redis-long');
});

it('gives the long queue connections a retry_after above the longest job timeout', function (): void {
    $longestTimeout = max(
        (new RunBackupJob(new User))->timeout,
        (new SendNotificationCampaignJob(new NotificationCampaign))->timeout,
    );

    // A `retry_after` below the timeout releases the job back to the queue
    // while it is still running, so a second worker starts it in parallel.
    expect(config('queue.connections.redis-long.retry_after'))->toBeGreaterThan($longestTimeout)
        ->and(config('queue.connections.database-long.retry_after'))->toBeGreaterThan($longestTimeout);
});

it('points the cache store at a second redis instance when configured', function (): void {
    $_ENV['REDIS_CACHE_HOST'] = '10.0.0.5';
    $_ENV['REDIS_CACHE_PORT'] = '6380';

    try {
        $database = require base_path('config/database.php');
    } finally {
        unset($_ENV['REDIS_CACHE_HOST'], $_ENV['REDIS_CACHE_PORT']);
    }

    // The whole point of the split: cache on the evictable instance, and the
    // default connection — queue, sessions, locks — left where it was.
    expect($database['redis']['cache']['host'])->toBe('10.0.0.5')
        ->and($database['redis']['cache']['port'])->toBe('6380')
        ->and($database['redis']['default']['host'])->toBe('127.0.0.1')
        ->and($database['redis']['default']['port'])->toBe('6379');
});

it('falls back to the shared redis keys when no cache instance is configured', function (): void {
    $_ENV['REDIS_HOST'] = '10.0.0.9';
    $_ENV['REDIS_PORT'] = '6390';

    try {
        $database = require base_path('config/database.php');
    } finally {
        unset($_ENV['REDIS_HOST'], $_ENV['REDIS_PORT']);
    }

    // A single-instance setup — local, CI — needs no REDIS_CACHE_* keys at all.
    expect($database['redis']['cache']['host'])->toBe('10.0.0.9')
        ->and($database['redis']['cache']['port'])->toBe('6390');
});

it('keeps cache locks off the evictable cache instance', function (): void {
    // The cache instance runs allkeys-lru in production. An evicted cache entry
    // is a recomputation; an evicted lock lets `withoutOverlapping` double-run.
    expect(config('cache.stores.redis.connection'))->toBe('cache')
        ->and(config('cache.stores.redis.lock_connection'))->toBe('default');
});

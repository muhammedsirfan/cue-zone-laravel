<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\Fcm\FcmService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Finishes unsubscribing a token from topics Firebase refused, after the device
 * row that recorded them was deleted. Without it the phone keeps receiving a
 * topic nobody can retry any more.
 *
 * The payload holds the raw token, since Firebase needs it to unsubscribe. A job
 * that gives up keeps it in `failed_jobs` until `queue:prune-failed` removes it.
 * Unsubscribing is idempotent, so a retry repeats every topic. It throws to be
 * retried, so on the `sync` queue a refusal surfaces in the request that queued it.
 */
final class RetryTopicUnsubscribe implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @param  array<int, string>  $topics
     */
    public function __construct(
        public readonly string $token,
        public readonly array $topics,
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(FcmService $fcm): void
    {
        $stuck = array_filter(
            $this->topics,
            fn (string $topic): bool => $fcm->unsubscribeFromTopic($topic, [$this->token]) !== [],
        );

        if ($stuck !== []) {
            throw new RuntimeException('Firebase refused to unsubscribe a token from '.count($stuck).' topic(s).');
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Gave up unsubscribing a deleted device from its topics.', [
            'topics' => $this->topics,
            'token' => 'sha256:'.mb_substr(hash('sha256', $this->token), 0, 12),
        ]);
    }
}

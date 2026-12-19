<?php

declare(strict_types=1);

namespace App\Support\Fcm;

use App\Models\CustomerDevice;
use App\Models\UserDevice;
use App\Support\Notifications\DeliveryResult;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\SendReport;

/**
 * The only class that talks to Firebase Cloud Messaging. Resolves {@see Messaging}
 * lazily, so with `push.enabled` off every send short-circuits to
 * {@see DeliveryResult::skipped()} instead of throwing.
 *
 * @phpstan-type FailureSummary array{
 *     outcome: string,
 *     error: string,
 *     reason: string,
 *     tokens_affected: int,
 *     sample_token: string,
 * }
 */
final class FcmService
{
    public function isEnabled(): bool
    {
        return (bool) config('push.enabled', false);
    }

    /**
     * Chunked because `sendMulticast()` sends one HTTP request per token, so
     * chunking bounds how long a single job holds a worker.
     *
     * @param  array<int, string>  $tokens
     */
    public function sendToTokens(array $tokens, PushMessage $message): DeliveryResult
    {
        if (! $this->isEnabled() || $tokens === []) {
            return $this->isEnabled() ? new DeliveryResult : DeliveryResult::skipped();
        }

        $cloudMessage = $message->toCloudMessage();
        $result = new DeliveryResult;

        /** @var array<string, FailureSummary> $failures */
        $failures = [];

        foreach (array_chunk(array_values($tokens), $this->chunkSize()) as $chunk) {
            $report = $this->messaging()->sendMulticast($cloudMessage, $chunk);

            $sent = 0;
            $failed = 0;
            $dead = [];

            foreach ($report->getItems() as $item) {
                $outcome = TokenOutcome::classify($item);

                if ($outcome === TokenOutcome::Delivered) {
                    $sent++;

                    continue;
                }

                $failed++;
                $this->recordFailure($failures, $item, $outcome);

                if ($outcome === TokenOutcome::Dead && ($token = $this->tokenOf($item)) !== null) {
                    $dead[] = $token;
                }
            }

            $result = $result->merge(new DeliveryResult(
                sent: $sent,
                failed: $failed,
                deadAddresses: $dead,
            ));
        }

        $this->logFailures($failures);

        return $result;
    }

    /**
     * Firebase does the fan-out, so there is no per-device report or count.
     */
    public function sendToTopic(string $topic, PushMessage $message): DeliveryResult
    {
        if (! $this->isEnabled()) {
            return DeliveryResult::skipped();
        }

        $this->messaging()->send($message->toCloudMessage()->withTopic($topic));

        return new DeliveryResult;
    }

    /**
     * Firebase reports a refused token per token instead of throwing, so the
     * caller learns who is NOT subscribed from the return value.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, string> The tokens Firebase refused.
     */
    public function subscribeToTopic(string $topic, array $tokens): array
    {
        return $this->changeTopic('subscribe', $topic, $tokens);
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array<int, string> The tokens Firebase could not unsubscribe.
     */
    public function unsubscribeFromTopic(string $topic, array $tokens): array
    {
        return $this->changeTopic('unsubscribe', $topic, $tokens);
    }

    /**
     * Reconcile a device's topic subscriptions with Firebase. Called on
     * registration, which also re-subscribes a rotated token.
     *
     * @param  array<int, string>  $desired
     * @param  array<int, string>  $current
     * @return array<int, string> The topics the token now holds: a refused
     *                            subscribe is left out and a refused unsubscribe stays.
     */
    public function syncTopics(string $token, array $desired, array $current = []): array
    {
        if (! $this->isEnabled()) {
            return $current;
        }

        $stuck = [];

        foreach (array_diff($current, $desired) as $topic) {
            if ($this->unsubscribeFromTopic($topic, [$token]) !== []) {
                $stuck[] = $topic;
            }
        }

        $refused = [];

        foreach (array_diff($desired, $current) as $topic) {
            if ($this->subscribeToTopic($topic, [$token]) !== []) {
                $refused[] = $topic;
            }
        }

        return [...array_values(array_diff($desired, $refused)), ...$stuck];
    }

    /**
     * @param  array<int, string>  $tokens
     */
    public function retireDeadTokens(array $tokens): int
    {
        $reason = 'Firebase reported this token as unregistered or invalid.';

        return UserDevice::markFailed($tokens, $reason) + CustomerDevice::markFailed($tokens, $reason);
    }

    /**
     * @param  'subscribe'|'unsubscribe'  $action
     * @param  array<int, string>  $tokens
     * @return array<int, string>
     */
    private function changeTopic(string $action, string $topic, array $tokens): array
    {
        if (! $this->isEnabled() || $tokens === []) {
            return [];
        }

        $failed = [];

        foreach (array_chunk(array_values($tokens), $this->topicChunkSize()) as $chunk) {
            $results = $action === 'subscribe'
                ? $this->messaging()->subscribeToTopic($topic, $chunk)
                : $this->messaging()->unsubscribeFromTopic($topic, $chunk);

            // A refused request comes back as an error string in place of the
            // per-token map, which fails every token in the chunk. A result that
            // is missing is no confirmation either, so it counts as failed.
            $perToken = $results[$topic] ?? 'MISSING';

            foreach ($chunk as $token) {
                $result = is_array($perToken) ? ($perToken[$token] ?? 'MISSING') : $perToken;

                if ($result === 'OK') {
                    continue;
                }

                $failed[] = $token;

                Log::warning("FCM could not {$action} a token.", [
                    'topic' => $topic,
                    'reason' => $result,
                    'token' => $this->redactToken($token),
                ]);
            }
        }

        return $failed;
    }

    private function messaging(): Messaging
    {
        return app(Messaging::class);
    }

    private function chunkSize(): int
    {
        return max(1, (int) config('push.chunk_size', 100));
    }

    private function topicChunkSize(): int
    {
        return max(1, (int) config('push.topic_chunk_size', 1000));
    }

    private function tokenOf(SendReport $report): ?string
    {
        $value = $report->target()->value();

        return $value === '' ? null : $value;
    }

    /**
     * Accumulates one entry per distinct error rather than per token. A rejected
     * payload fails every device with the same message, which would otherwise
     * write one identical line per device.
     *
     * @param  array<string, FailureSummary>  $failures
     */
    private function recordFailure(array &$failures, SendReport $report, TokenOutcome $outcome): void
    {
        $error = $report->error();
        $class = $error instanceof \Kreait\Firebase\Exception\MessagingException ? $error::class : 'unknown';
        $reason = $error?->getMessage() ?? 'Firebase returned no error detail.';
        $key = $class.'|'.$reason;

        if (isset($failures[$key])) {
            $failures[$key]['tokens_affected']++;

            return;
        }

        $failures[$key] = [
            'outcome' => $outcome->name,
            'error' => $class,
            'reason' => $reason,
            'tokens_affected' => 1,
            'sample_token' => $this->redactToken($this->tokenOf($report)),
        ];
    }

    /**
     * Without this a payload Firebase rejects outright — which fails every
     * device — surfaces only as a bare `failed` count on the campaign.
     *
     * @param  array<string, FailureSummary>  $failures
     */
    private function logFailures(array $failures): void
    {
        foreach ($failures as $failure) {
            Log::warning('FCM did not deliver a push notification.', $failure);
        }
    }

    /**
     * A token identifies a device, and a prefix of a 22-character installation
     * ID is over half of it, so a short hash is logged instead.
     */
    private function redactToken(?string $token): string
    {
        return $token === null || $token === ''
            ? 'unknown'
            : 'sha256:'.mb_substr(hash('sha256', $token), 0, 12);
    }
}

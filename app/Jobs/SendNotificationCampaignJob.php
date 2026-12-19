<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\CampaignChannelEnum;
use App\Enums\CampaignStateEnum;
use App\Events\CampaignStatusUpdated;
use App\Models\CampaignChannelDelivery;
use App\Models\NotificationCampaign;
use App\Models\User;
use App\Notifications\CampaignCompleted;
use App\Support\Notifications\CampaignAudience;
use App\Support\Notifications\CampaignChannelManager;
use App\Support\Notifications\CampaignDeliveryLedger;
use App\Support\Notifications\ChannelStoppedSending;
use App\Support\Notifications\Contracts\CampaignChannel;
use App\Support\Notifications\Contracts\ChecksBeforeSending;
use App\Support\Notifications\Contracts\SettlesDeliveryLater;
use App\Support\Notifications\CustomerCampaignAudience;
use App\Support\Notifications\DeliveryResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Fans a campaign out over each of its channels, streaming progress via
 * {@see CampaignStatusUpdated} and finishing with a {@see CampaignCompleted}
 * notification.
 *
 * Each channel gets its own {@see CampaignChannelDelivery} row, because a
 * multi-channel send has no single truthful outcome — mail can succeed while
 * push fails. The campaign's own `state` and counters are roll-ups of those.
 */
final class SendNotificationCampaignJob implements ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;

    public int $timeout = 900;

    /**
     * Retried because the common failures — an FCM outage, a mail transport
     * blip — are transient. Safe to retry: each channel records its own
     * delivery row, and a channel already marked sent is skipped, so a second
     * attempt only picks up what did not land.
     */
    public int $tries = 3;

    /**
     * Whether any channel failed in a way another attempt could fix.
     *
     * A misconfigured channel is not one of those: retrying it three times just
     * delays the same message by five minutes, so only a thrown send is worth
     * another go.
     */
    private bool $retryable = false;

    /**
     * On the long queue: a 900s timeout outlives the default connection's 90s
     * `retry_after`, and the per-channel "already sent" check is not atomic
     * across concurrent attempts — that would be a double delivery.
     */
    public function __construct(public readonly NotificationCampaign $campaign)
    {
        $this->onQueue(config('queue.long_queue'));

        if ($connection = config('queue.long_connection')) {
            $this->onConnection($connection);
        }
    }

    /** Seconds between attempts. */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(CampaignChannelManager $channels): void
    {
        $campaign = $this->campaign;

        try {
            $campaign->forceFill([
                'state' => CampaignStateEnum::Sending,
                'recipients_count' => $this->recipientCount(),
            ])->save();

            $this->broadcastProgress();

            $selected = $campaign->channelCases();

            if ($selected === []) {
                $this->markFailed('This campaign has no delivery channels selected.');

                return;
            }

            foreach ($selected as $channel) {
                $this->runChannel($channels->for($channel));
            }
        } catch (Throwable $e) {
            report($e);

            // Hand a transient failure back to the queue. Only the final attempt
            // records the campaign as failed and tells the operator, so a blip
            // does not produce a "failed" notification for a send that then
            // succeeds on retry.
            if ($this->attempts() < $this->tries) {
                throw $e;
            }

            $this->markFailed($e->getMessage());

            return;
        }

        // Outside the catch: this throws to request a retry, and must not be
        // caught and turned into a permanent failure by the block above.
        $this->finish();
    }

    public function failed(Throwable $exception): void
    {
        $this->markFailed($exception->getMessage());
    }

    /**
     * Settle the campaign, or ask the queue for another attempt at the channels
     * that did not land. Retrying is safe because a channel already marked sent
     * is skipped, so only the failures are tried again.
     */
    private function finish(): void
    {
        if ($this->retryable && $this->attempts() < $this->tries) {
            $this->rollUp(finalise: false);

            throw new RuntimeException(
                'One or more channels did not deliver; retrying those channels.',
            );
        }

        $this->rollUp();

        $delivered = $this->campaign->refresh()->state === CampaignStateEnum::Sent;

        $this->announce($delivered, $this->summarise());
    }

    /**
     * One channel's send, recorded on its own row so a retry can skip it and a
     * failure here cannot claim the channels that succeeded.
     */
    private function runChannel(CampaignChannel $channel): void
    {
        $delivery = $this->deliveryFor($channel->channel());

        // Idempotent retry: a channel that already landed must never re-send
        // because a *different* channel failed.
        if ($delivery->state === CampaignStateEnum::Sent) {
            return;
        }

        $configurationError = $channel->configurationError();

        if ($configurationError !== null) {
            $delivery->forceFill([
                'state' => CampaignStateEnum::Failed,
                'failure_reason' => $configurationError,
                'completed_at' => now(),
            ])->save();

            return;
        }

        // Re-checked now, not only when composed: a cap may have been used up
        // since a scheduled campaign was saved. Not retryable for the same reason.
        $refusal = $channel instanceof ChecksBeforeSending ? $channel->refusalFor($this->campaign) : null;

        if ($refusal !== null) {
            $delivery->forceFill([
                'state' => CampaignStateEnum::Failed,
                'failure_reason' => $refusal,
                'completed_at' => now(),
            ])->save();

            return;
        }

        $delivery->forceFill([
            'state' => CampaignStateEnum::Sending,
            'reachable_count' => $channel->reachableCount($this->campaign),
            'started_at' => now(),
        ])->save();

        $this->broadcastProgress();

        $counts = static fn (DeliveryResult $result): array => $channel instanceof SettlesDeliveryLater
            ? []
            : ['sent_count' => $result->sent, 'failed_count' => $result->failed];

        try {
            $result = $channel->send(
                $this->campaign,
                function (DeliveryResult $progress) use ($delivery, $counts): void {
                    $delivery->forceFill($counts($progress))->save();

                    $this->rollUp(finalise: false);
                    $this->broadcastProgress();
                },
            );

            $delivery->forceFill([
                'state' => $result->skipped ? CampaignStateEnum::Draft : CampaignStateEnum::Sent,
                ...$counts($result),
                'failure_reason' => $result->skipped ? 'Nothing to send on this channel.' : null,
                'completed_at' => now(),
            ])->save();
        } catch (ChannelStoppedSending $e) {
            $delivery->forceFill([
                'state' => CampaignStateEnum::Failed,
                'failure_reason' => $e->getMessage(),
                'completed_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            // Scoped to this channel: the loop continues, so one provider being
            // down does not silently cancel the others.
            report($e);

            $this->retryable = true;

            $delivery->forceFill([
                'state' => CampaignStateEnum::Failed,
                'failure_reason' => $e->getMessage(),
                'completed_at' => now(),
            ])->save();
        }
    }

    private function deliveryFor(CampaignChannelEnum $channel): CampaignChannelDelivery
    {
        return CampaignChannelDelivery::query()->firstOrCreate(['campaign_id' => $this->campaign->id, 'channel' => $channel->value], ['state' => CampaignStateEnum::Queued]);
    }

    /**
     * Collapses the per-channel rows onto the campaign, which is what the list
     * table sorts on and the export reads.
     */
    private function rollUp(bool $finalise = true): void
    {
        CampaignDeliveryLedger::rollUp($this->campaign);

        $deliveries = $this->campaign->deliveries()->get();

        $attributes = [];

        if ($finalise) {
            // Any channel failing makes the campaign a failure: reporting "sent"
            // when half the audience got nothing is the more harmful lie.
            $anyFailed = $deliveries->contains(
                fn (CampaignChannelDelivery $delivery): bool => $delivery->state === CampaignStateEnum::Failed,
            );

            $attributes['state'] = $anyFailed ? CampaignStateEnum::Failed : CampaignStateEnum::Sent;
            $attributes['sent_at'] = now();
            $attributes['failure_reason'] = $anyFailed
                ? $this->channelFailureSummary($deliveries)
                : null;
        }

        $this->campaign->forceFill($attributes)->save();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, CampaignChannelDelivery>  $deliveries
     */
    private function channelFailureSummary(\Illuminate\Support\Collection $deliveries): string
    {
        return $deliveries
            ->filter(fn (CampaignChannelDelivery $d): bool => $d->state === CampaignStateEnum::Failed)
            ->map(fn (CampaignChannelDelivery $d): string => "{$d->channel->label()}: {$d->failure_reason}")
            ->implode(' ');
    }

    /**
     * A topic send is fanned out by Firebase, so its audience is unknowable.
     */
    private function recipientCount(): int
    {
        if ($this->campaign->audience->isTopic()) {
            return 0;
        }

        if ($this->campaign->audience->isCustomer()) {
            return CustomerCampaignAudience::fromCampaign($this->campaign)
                ->recipientCount($this->campaign->channelCases(), $this->campaign->category);
        }

        return CampaignAudience::fromCampaign($this->campaign)
            ->userCount(CampaignChannelEnum::Fcm, $this->campaign->category);
    }

    private function summarise(): string
    {
        if ($this->campaign->audience->isTopic()) {
            return "Campaign \"{$this->campaign->title}\" was handed to Firebase for topic delivery.";
        }

        $campaign = $this->campaign->refresh();
        $channels = $campaign->deliveries->count();
        $summary = "Campaign \"{$campaign->title}\" sent to {$campaign->sent_count} recipient(s) across {$channels} channel(s).";

        $pending = (int) $campaign->deliveries->sum('pending_count');

        $summary = $campaign->failed_count > 0
            ? $summary." {$campaign->failed_count} failed."
            : $summary;

        return $pending > 0
            ? $summary." {$pending} email(s) still queued."
            : $summary;
    }

    private function markFailed(string $reason): void
    {
        $this->campaign->forceFill([
            'state' => CampaignStateEnum::Failed,
            'failure_reason' => $reason,
        ])->save();

        $this->announce(false, "Campaign \"{$this->campaign->title}\" failed: {$reason}");
    }

    /**
     * The event updates an open campaign screen; the notification reaches the
     * operator anywhere in the app.
     *
     * Never throws. This runs *after* the campaign is marked sent, so an
     * unreachable notification channel would otherwise reach the handler's
     * catch and rewrite a delivered campaign as failed.
     */
    private function announce(bool $successful, string $message): void
    {
        $this->broadcastProgress();

        try {
            $this->notifiableCreator()?->notify(
                new CampaignCompleted($successful, $message, $this->campaign->uuid),
            );
        } catch (Throwable $e) {
            Log::warning('Could not notify the campaign operator.', [
                'campaign' => $this->campaign->uuid,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Live progress is cosmetic, so a broadcaster outage is logged rather than
     * thrown. Otherwise a Reverb that is down aborts the whole send: this runs
     * before the first push, and its exception reaches the handler's catch.
     */
    private function broadcastProgress(): void
    {
        $event = CampaignStatusUpdated::for($this->campaign->refresh());

        if (! $event instanceof CampaignStatusUpdated) {
            return;
        }

        try {
            event($event);
        } catch (Throwable $e) {
            Log::warning('Could not broadcast campaign progress.', [
                'campaign' => $this->campaign->uuid,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The creator, only if they are still an active account.
     *
     * `creator()` is `withTrashed()` so the campaign's panel stays derivable
     * after the author is offboarded — but resolvable is not the same as
     * notifiable, and mailing someone who has left cuts against the erasure work.
     */
    private function notifiableCreator(): ?User
    {
        $creator = $this->campaign->creator;

        return $creator instanceof User && ! $creator->trashed() ? $creator : null;
    }
}

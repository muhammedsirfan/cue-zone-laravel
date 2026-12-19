<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Customer;
use App\Models\CustomerDevice;
use App\Support\Fcm\FcmService;
use App\Support\Notifications\TopicSubscriber;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Throwable;

/**
 * Moves a customer's devices on or off the customer topics after a consent or
 * status change. Queued so a Firebase outage never fails the preference save.
 *
 * The per-customer lock lives in {@see TopicSubscriber}, so a registration or
 * a resync cannot interleave with this job. Each device is reconciled on its own, so one failing token does not hold back
 * the others; a failed device releases the job for another attempt, which is
 * safe because a reconcile sends only the difference. A throw outside that
 * guard (database down) gets three attempts, not a day of them.
 */
#[MaxExceptions(3)]
final class SyncCustomerTopicsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Delays between attempts after a device failed, in seconds. */
    private const array RETRY_DELAYS = [60, 300, 900, 3600];

    public function __construct(public readonly int $customerId) {}

    /** One waiting sync per customer: a burst of changes needs a single run, which reads the latest choice. */
    public function uniqueId(): string
    {
        return (string) $this->customerId;
    }

    /** Bounded by time, not tries: waiting for the lock releases the job, and that must not use up its retries. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(TopicSubscriber $topics, FcmService $fcm): void
    {
        $customer = Customer::query()->withTrashed()->find($this->customerId);

        if ($customer === null) {
            return;
        }

        // With push off nothing reaches Firebase and the stored topics must stay as they are.
        // `customers:resync-topics` brings every device in step once push is on.
        if (! $fcm->isEnabled()) {
            return;
        }

        $failed = false;

        $customer->devices()->each(function (CustomerDevice $device) use ($topics, $customer, &$failed): void {
            try {
                $topics->syncCustomerDevice($device, $customer, $device->token);
            } catch (Throwable $throwable) {
                report($throwable);
                $failed = true;
            }
        });

        if ($failed) {
            $this->releaseForRetry();
        }
    }

    private function releaseForRetry(): void
    {
        $this->release(self::RETRY_DELAYS[min(max($this->attempts(), 1), count(self::RETRY_DELAYS)) - 1]);
    }
}

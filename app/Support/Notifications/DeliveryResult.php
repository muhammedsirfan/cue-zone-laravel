<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Aggregated outcome of sending one campaign over one channel.
 *
 * `deadAddresses` are destinations the provider says will never work again — an
 * unregistered FCM token today, a hard-bounced email address later — so the
 * channel can retire them rather than retrying forever.
 */
final readonly class DeliveryResult
{
    /**
     * @param  array<int, string>  $deadAddresses
     */
    public function __construct(
        public int $sent = 0,
        public int $failed = 0,
        public array $deadAddresses = [],
        public bool $skipped = false,
    ) {}

    /**
     * A send that never happened, because the channel is not configured.
     */
    public static function skipped(): self
    {
        return new self(skipped: true);
    }

    public function merge(self $other): self
    {
        return new self(
            sent: $this->sent + $other->sent,
            failed: $this->failed + $other->failed,
            deadAddresses: [...$this->deadAddresses, ...$other->deadAddresses],
            skipped: $this->skipped && $other->skipped,
        );
    }
}

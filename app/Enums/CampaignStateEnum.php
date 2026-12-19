<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Draft -> Scheduled -> Queued -> Sending -> Sent | Failed, or Cancelled from
 * either of the first two.
 *
 * Named "state", not "status": {@see \App\Traits\HasStatus} owns a `status`
 * column meaning active/inactive, and overloading it would break `scopeActive()`.
 */
enum CampaignStateEnum: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';

    /** Pulled before sending. Kept rather than deleted, so the record stands. */
    case Cancelled = 'cancelled';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => ['label' => $case->label(), 'value' => $case->value],
            self::cases(),
        );
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Sent, self::Failed, self::Cancelled], true);
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled], true);
    }
}

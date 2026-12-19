<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Facades\Lang;

/**
 * One flow for every vendor role: Received → Diagnosed → In repair → Ready → Delivered,
 * with On hold and Cancelled on the side. Any status can move to any other, so a
 * mistaken move is undone by moving back; the timeline keeps every change.
 */
enum TicketStatus: string
{
    case Received = 'received';
    case Diagnosed = 'diagnosed';
    case InRepair = 'in_repair';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case OnHold = 'on_hold';
    case Cancelled = 'cancelled';

    /**
     * @return list<string>
     */
    public static function openValues(): array
    {
        return array_values(array_map(fn (self $status): string => $status->value, array_filter(self::cases(), fn (self $status): bool => ! $status->isClosed())));
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status): array => ['label' => $status->label(), 'value' => $status->value], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Diagnosed => 'Diagnosed',
            self::InRepair => 'In repair',
            self::Ready => 'Ready for pickup',
            self::Delivered => 'Delivered',
            self::OnHold => 'On hold',
            self::Cancelled => 'Cancelled',
        };
    }

    /** The label a shop's customer reads, in their language (lang/{en,ar}/tickets.php). */
    public function customerLabel(string $locale): string
    {
        return Lang::get("tickets.status.{$this->value}", [], $locale);
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Delivered, self::Cancelled], true);
    }

    /**
     * Position in the main flow; null for the side statuses.
     */
    public function step(): ?int
    {
        return match ($this) {
            self::Received => 1,
            self::Diagnosed => 2,
            self::InRepair => 3,
            self::Ready => 4,
            self::Delivered => 5,
            self::OnHold, self::Cancelled => null,
        };
    }

    /**
     * Going back a step, or reopening a closed ticket, is a correction and needs a reason.
     */
    public function isCorrectionTo(self $to): bool
    {
        if ($this === self::Cancelled) {
            return true;
        }

        return $this->step() !== null && $to->step() !== null && $to->step() < $this->step();
    }
}

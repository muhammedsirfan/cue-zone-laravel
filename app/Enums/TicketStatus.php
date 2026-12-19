<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Facades\Lang;

/**
 * The one workflow every shop uses (SRS FR-TK-7): Intake → Inspection → Estimate
 * → Approval → Repair → Testing → Handover, with Cancelled on the side. Which
 * move is allowed, and what it needs first, is in {@see \App\Support\Tickets\Workflow}.
 */
enum TicketStatus: string
{
    case Intake = 'intake';
    case Inspection = 'inspection';
    case Estimate = 'estimate';
    case Approval = 'approval';
    case Repair = 'repair';
    case Testing = 'testing';
    case Handover = 'handover';
    case Cancelled = 'cancelled';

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
            self::Intake => 'Intake',
            self::Inspection => 'Inspection',
            self::Estimate => 'Estimate',
            self::Approval => 'Approval',
            self::Repair => 'Repair',
            self::Testing => 'Testing',
            self::Handover => 'Handover',
            self::Cancelled => 'Cancelled',
        };
    }

    /** What a shop's customer reads, in their language (lang/{en,ar}/tickets.php). */
    public function customerLabel(string $locale): string
    {
        return Lang::get("tickets.status.{$this->value}", [], $locale);
    }

    /** Position in the main flow; null for Cancelled. */
    public function step(): ?int
    {
        return $this === self::Cancelled ? null : array_search($this, self::cases(), true) + 1;
    }

    /** A step where the shop may pause the job. */
    public function allowsHold(): bool
    {
        return in_array($this, [self::Inspection, self::Approval, self::Repair], true);
    }
}

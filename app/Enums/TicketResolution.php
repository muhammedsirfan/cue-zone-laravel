<?php

declare(strict_types=1);

namespace App\Enums;

/** How a ticket ended. Reopening clears it. */
enum TicketResolution: string
{
    case Repaired = 'repaired';
    case ReturnedUnrepaired = 'returned_unrepaired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Repaired => 'Repaired',
            self::ReturnedUnrepaired => 'Returned unrepaired',
            self::Cancelled => 'Cancelled',
        };
    }
}

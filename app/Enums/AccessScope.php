<?php

declare(strict_types=1);

namespace App\Enums;

/** How far a vendor role's permission reaches (SRS Appendix A). */
enum AccessScope: string
{
    case None = 'none';
    case Assigned = 'assigned';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::None => 'No access',
            self::Assigned => 'Assigned tickets only',
            self::All => 'All',
        };
    }
}

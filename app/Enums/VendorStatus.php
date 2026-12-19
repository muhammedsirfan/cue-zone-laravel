<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of a vendor account (SRS FR-SA-5, FR-PL-5). The daily billing check
 * moves a vendor between Trial, Active, DueSoon, Overdue and Suspended; the
 * Super Admin can also suspend or deactivate one by hand. Users of a suspended
 * or deactivated vendor cannot sign in, and their sessions end on the next request.
 */
enum VendorStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';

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
            self::Trial => 'Trial',
            self::Active => 'Active',
            self::DueSoon => 'Due soon',
            self::Overdue => 'Overdue',
            self::Suspended => 'Suspended',
            self::Deactivated => 'Deactivated',
        };
    }

    public function allowsSignIn(): bool
    {
        return ! in_array($this, [self::Suspended, self::Deactivated], true);
    }
}

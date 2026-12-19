<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a vendor's own job role (Receptionist, Technician, Manager…) may do.
 * Stored per role as `permission => scope`. The Vendor Admin always has All.
 */
enum VendorPermission: string
{
    case TicketsView = 'tickets.view';
    case TicketsCreate = 'tickets.create';
    case TicketsUpdate = 'tickets.update';
    case TicketsAssign = 'tickets.assign';
    case Customers = 'customers';

    /**
     * @return list<array{key: string, label: string, scopes: list<array{label: string, value: string}>}>
     */
    public static function matrix(): array
    {
        return array_map(fn (self $permission): array => [
            'key' => $permission->value,
            'label' => $permission->label(),
            'scopes' => array_map(fn (AccessScope $scope): array => ['label' => $scope->label(), 'value' => $scope->value], $permission->scopes()),
        ], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::TicketsView => 'View tickets',
            self::TicketsCreate => 'Raise tickets',
            self::TicketsUpdate => 'Work on tickets (change status, add notes)',
            self::TicketsAssign => 'Assign tickets to staff',
            self::Customers => 'Customers and devices',
        };
    }

    /**
     * @return list<AccessScope>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::TicketsView, self::TicketsUpdate => AccessScope::cases(),
            default => [AccessScope::None, AccessScope::All],
        };
    }
}

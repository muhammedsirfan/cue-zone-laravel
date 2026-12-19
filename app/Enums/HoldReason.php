<?php

declare(strict_types=1);

namespace App\Enums;

enum HoldReason: string
{
    case WaitingParts = 'waiting_parts';
    case WaitingCustomer = 'waiting_customer';
    case Other = 'other';

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $reason): array => ['label' => $reason->label(), 'value' => $reason->value], self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::WaitingParts => 'Waiting for parts',
            self::WaitingCustomer => 'Waiting for the customer',
            self::Other => 'Other',
        };
    }
}

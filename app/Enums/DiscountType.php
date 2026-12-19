<?php

declare(strict_types=1);

namespace App\Enums;

enum DiscountType: string
{
    case FixedPrice = 'fixed_price';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::FixedPrice => 'Fixed offer price',
            self::Percent => 'Percentage off',
        };
    }

    public function apply(string $monthlyPrice, string $value): string
    {
        return match ($this) {
            self::FixedPrice => number_format((float) $value, 2, '.', ''),
            self::Percent => number_format(max(0, (float) $monthlyPrice * (1 - (float) $value / 100)), 2, '.', ''),
        };
    }
}

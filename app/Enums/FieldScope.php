<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a custom field's answer lives: on the device (brand, model, serial —
 * asked once, kept for every later visit) or on the visit (problem,
 * accessories — asked on every ticket).
 */
enum FieldScope: string
{
    case Device = 'device';
    case Visit = 'visit';

    public function label(): string
    {
        return match ($this) {
            self::Device => 'Device detail',
            self::Visit => 'Visit detail',
        };
    }
}

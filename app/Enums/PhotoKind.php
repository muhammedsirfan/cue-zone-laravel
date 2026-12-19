<?php

declare(strict_types=1);

namespace App\Enums;

enum PhotoKind: string
{
    case Intake = 'intake';
    case Inspection = 'inspection';
    case Repair = 'repair';
    case Handover = 'handover';
    case Other = 'other';

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind): array => ['label' => $kind->label(), 'value' => $kind->value], self::cases());
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

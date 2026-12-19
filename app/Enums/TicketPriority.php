<?php

declare(strict_types=1);

namespace App\Enums;

/** How urgent a job is. Shown to staff; it changes no rule. */
enum TicketPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';
    case Urgent = 'urgent';

    /**
     * @return list<array{label: string, value: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $priority): array => ['label' => $priority->label(), 'value' => $priority->value], self::cases());
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\Entity;
use App\Enums\FoundationEntity;
use App\Enums\ProjectEntity;
use ValueError;

/**
 * Resolves an entity across the foundation's and the project's enums.
 *
 * The split exists so a project can add entities without editing a
 * `Foundation*` file; everything that used to call `Entities::all()` or
 * `Entities::tryFrom()` comes here instead.
 */
final class Entities
{
    private const array GROUP_ORDER = ['General', 'Access control', 'Engagement', 'System'];

    /**
     * The entity groups in display order: the foundation's first, then any a
     * project adds.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        $seen = array_values(array_unique(array_map(
            static fn (Entity $entity): string => $entity->group(),
            self::all(),
        )));

        return array_values(array_unique([
            ...array_values(array_intersect(self::GROUP_ORDER, $seen)),
            ...$seen,
        ]));
    }

    /**
     * @return list<Entity>
     */
    public static function all(): array
    {
        return [...FoundationEntity::cases(), ...ProjectEntity::cases()];
    }

    public static function tryFrom(string $value): ?Entity
    {
        foreach (self::all() as $entity) {
            if ($entity->value === $value) {
                return $entity;
            }
        }

        return null;
    }

    public static function from(string $value): Entity
    {
        return self::tryFrom($value) ?? throw new ValueError(
            "\"{$value}\" is not a valid entity.",
        );
    }

    /** Whether a value names an entity this app defines. */
    public static function has(string $value): bool
    {
        return self::tryFrom($value) instanceof Entity;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (Entity $entity): string => $entity->value, self::all());
    }
}

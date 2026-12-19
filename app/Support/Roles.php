<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\HasEditablePermissions;
use App\Contracts\Role;
use App\Enums\FoundationRole;
use App\Enums\PermissionEnum;
use App\Enums\ProjectRole;
use LogicException;
use ValueError;

/**
 * Resolves a built-in role across the foundation's and the project's enums.
 *
 * `tryFrom()` returning null is how the app distinguishes a built-in (main)
 * role from a sub-role created through the dashboard.
 */
final class Roles
{
    /** @var list<Role> */
    private static array $fakes = [];

    /**
     * @return list<Role>
     */
    public static function all(): array
    {
        return [...FoundationRole::cases(), ...ProjectRole::cases(), ...self::$fakes];
    }

    /**
     * Test seam: the foundation ships no built-in role with an editable part,
     * so tests register fixture roles here. Pair with {@see self::flushFakes()}.
     */
    public static function fake(Role ...$roles): void
    {
        throw_unless(app()->runningUnitTests(), LogicException::class, 'Roles::fake() is a test seam.');

        self::$fakes = array_values($roles);
    }

    public static function flushFakes(): void
    {
        self::$fakes = [];
    }

    public static function tryFrom(string $value): ?Role
    {
        foreach (self::all() as $role) {
            if ($role->value === $value) {
                return $role;
            }
        }

        return null;
    }

    public static function from(string $value): Role
    {
        return self::tryFrom($value) ?? throw new ValueError(
            "\"{$value}\" is not a built-in role.",
        );
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (Role $role): string => $role->value, self::all());
    }

    /**
     * The editable part of a built-in role, bounded to delegatable permissions.
     * Null when the role declares none, none of it is delegatable, or its fixed
     * part is null ("all permissions"), so the role stays locked in the Roles UI.
     *
     * @return list<string>|null
     */
    public static function editablePart(Role $role): ?array
    {
        if (! $role instanceof HasEditablePermissions || $role->permissions() === null) {
            return null;
        }

        $editable = array_values(array_intersect($role->editablePermissions(), PermissionEnum::delegatable()));

        return $editable === [] ? null : $editable;
    }
}

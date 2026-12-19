<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\ActionEnum;
use BackedEnum;

/**
 * A thing the app grants permissions over.
 *
 * Entities are split across {@see \App\Enums\FoundationEntity} (shipped by the
 * foundation) and {@see \App\Enums\ProjectEntity} (owned by the project), so
 * callers type against this contract and resolve through
 * {@see \App\Support\Entities}. Extending BackedEnum keeps `$entity->value`
 * working everywhere.
 */
interface Entity extends BackedEnum
{
    /**
     * The actions this entity exposes. Drives the permission matrix.
     *
     * @return list<ActionEnum>
     */
    public function actions(): array;

    /**
     * Whether a main user may grant this entity's permissions to a sub-role.
     * Management entities (roles, users, backups, system) never are — only
     * main users hold them, in code.
     */
    public function isDelegatable(): bool;

    /** The name people see for this entity in the role form. */
    public function label(): string;

    /** The role form section this entity is listed under. */
    public function group(): string;

    /** One sentence on what holding this entity's permissions allows. */
    public function description(): string;

    /** The permission name for one action, e.g. `read.users`. */
    public function key(ActionEnum $action): string;
}

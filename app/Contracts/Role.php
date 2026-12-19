<?php

declare(strict_types=1);

namespace App\Contracts;

use BackedEnum;

/**
 * A built-in (system) role, defined entirely in code: its panel, delegation
 * capability, and permission set are static and cannot be changed through the
 * dashboard. The Roles UI only ever creates *sub-roles*. The one exception is a
 * role that also implements {@see HasEditablePermissions}: the super-admin may
 * edit that declared part, while `permissions()` stays the fixed part.
 *
 * Split across {@see \App\Enums\FoundationRole} and
 * {@see \App\Enums\ProjectRole}; resolve through {@see \App\Support\Roles}.
 */
interface Role extends BackedEnum
{
    public function panel(): Panel;

    /**
     * The role's rank in the impersonation hierarchy. A user may only
     * impersonate users whose level is strictly lower than their own (the
     * super-admin bypasses this). Built-in roles sit above every sub-role.
     */
    public function level(): int;

    /** Whether holders may create sub-roles/sub-users within their panel. */
    public function canDelegate(): bool;

    /**
     * The static permission names granted to this role. `null` means "all
     * permissions" (the super-admin).
     *
     * @return list<string>|null
     */
    public function permissions(): ?array;
}

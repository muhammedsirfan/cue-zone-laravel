<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * A built-in role with a part the super-admin edits in the Roles UI;
 * `permissions()` stays the fixed part.
 *
 * On each seed, `PermissionsSeeder` starts the role with
 * `defaultEditablePermissions()` only when that run creates the role; an existing
 * role keeps the selection it holds within the fixed and editable parts, even an
 * empty one, so a role that adopts the contract keeps what it already holds. A permission created
 * by that seed run is added only to a role that already existed and answers
 * `grantsNewEditablePermissions()` true. Removing a permission from the editable
 * part does not remove it from sub-roles that holders already created.
 */
interface HasEditablePermissions
{
    /** @return list<string> permission names the super-admin may grant or revoke; only delegatable ones count */
    public function editablePermissions(): array;

    /** @return list<string> the editable permissions a newly created role starts with */
    public function defaultEditablePermissions(): array;

    /** Whether a permission that did not exist before this seed run is granted automatically. */
    public function grantsNewEditablePermissions(): bool;
}

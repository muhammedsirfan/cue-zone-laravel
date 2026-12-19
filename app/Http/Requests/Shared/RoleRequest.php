<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Http\Requests\BaseFormRequest;
use App\Models\Role;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Shared validation for creating/updating sub-roles. The panel is not user-
 * selectable (a sub-role always inherits the creator's panel), so the only
 * delegation invariant enforced here is de-escalation: every granted permission
 * must be one the actor themselves holds.
 */
abstract class RoleRequest extends BaseFormRequest
{
    /**
     * Name rule differs between create (plain unique) and update (unique except
     * the current role).
     *
     * @return array<int, mixed>
     */
    abstract protected function nameRule(): array;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    final public function rules(): array
    {
        return [
            'name' => $this->nameRule(),
            // Impersonation rank — a sub-role must sit strictly below its creator.
            'level' => ['nullable', 'integer', 'min:1', 'max:'.max(1, $this->user()->roleLevel() - 1)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', Rule::in($this->grantablePermissionIds())],
        ];
    }

    /**
     * Permission ids this request may submit: what the actor can grant, plus
     * whatever the role already holds.
     *
     * Retaining an existing permission is not an escalation — the role has it
     * either way — but rejecting it would be: a role holding a permission the
     * current actor cannot grant (their own permissions were reduced, or a
     * higher-ranked user created it) would 422 on every save, leaving the role
     * permanently uneditable. The alternative, silently dropping those ids,
     * would revoke permissions nobody asked to revoke.
     *
     * @return list<int>
     */
    private function grantablePermissionIds(): array
    {
        $assignable = $this->user()->assignablePermissionIds()->all();

        $role = $this->route('role');

        if (! $role instanceof Role) {
            return $assignable;
        }

        return array_values(array_unique([
            ...$assignable,
            ...$role->permissions()->pluck('id')->all(),
        ]));
    }
}

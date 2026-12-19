<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Models\Role;

final class UpdateRoleRequest extends RoleRequest
{
    public function authorize(): bool
    {
        $role = $this->role();

        // A built-in role is editable only through its declared editable part;
        // the policy already keeps everyone but the super-admin out.
        return $this->user()->can('update', $role)
            && (! $role->isSystem() || $role->editablePart() !== null);
    }

    /**
     * @return array<int, mixed>
     */
    protected function nameRule(): array
    {
        // A built-in role keeps the name its code gives it; any submitted name is ignored.
        if ($this->role()->isSystem()) {
            return ['nullable', 'string'];
        }

        return ['required', 'string', 'max:255', 'unique:roles,name,'.$this->role()->id];
    }

    private function role(): Role
    {
        return $this->route('role');
    }
}

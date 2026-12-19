<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Models\Role;

final class StoreRoleRequest extends RoleRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Role::class);
    }

    /**
     * @return array<int, mixed>
     */
    protected function nameRule(): array
    {
        return ['required', 'string', 'max:255', 'unique:roles,name'];
    }
}

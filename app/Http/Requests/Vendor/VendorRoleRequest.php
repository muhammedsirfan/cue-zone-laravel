<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Enums\AccessScope;
use App\Enums\VendorPermission;
use App\Http\Requests\BaseFormRequest;
use App\Models\VendorRole;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class VendorRoleRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return VendorAccess::isVendorAdmin($this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $role = $this->route('role');

        $rules = [
            'name' => ['required', 'string', 'max:60', Rule::unique('vendor_roles', 'name')
                ->where('vendor_id', app(VendorContext::class)->id())
                ->ignore($role instanceof VendorRole ? $role->id : null)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['required', 'array'],
        ];

        foreach (VendorPermission::cases() as $permission) {
            $rules["permissions.{$permission->value}"] = ['required', Rule::in(array_map(fn (AccessScope $scope): string => $scope->value, $permission->scopes()))];
        }

        return $rules;
    }
}

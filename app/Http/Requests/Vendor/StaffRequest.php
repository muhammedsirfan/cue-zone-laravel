<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StaffRequest extends BaseFormRequest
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
        $staff = $this->route('staff');
        $editing = $staff instanceof User;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($editing ? $staff->id : null)],
            'password' => [$editing ? 'nullable' : 'required', 'string', Password::default()],
            'vendor_role_id' => ['required', 'string', Rule::exists('vendor_roles', 'uuid')->where('vendor_id', app(VendorContext::class)->id())],
            'job_title' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['required', 'boolean'],
        ];
    }
}

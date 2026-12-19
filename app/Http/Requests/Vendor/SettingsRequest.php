<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Http\Requests\BaseFormRequest;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Contracts\Validation\ValidationRule;

final class SettingsRequest extends BaseFormRequest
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
        return [
            'display_name' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'string', 'max:255'],
            'brand_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'tax_number' => ['nullable', 'string', 'max:64'],
            'tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ticket_terms' => ['nullable', 'string', 'max:2000'],
            'ticket_prefix' => ['required', 'string', 'min:1', 'max:6', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ticket_prefix.regex' => 'Use capital letters and digits only, for example QZ.'];
    }
}

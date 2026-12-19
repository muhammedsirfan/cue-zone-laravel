<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

/** The business fields shared by vendor onboarding and edit. */
final class VendorDetailsRules
{
    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'industry_id' => ['nullable', 'string', Rule::exists('industries', 'uuid')->whereNull('deleted_at')],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'country_code' => ['required', Rule::in(['AE', 'IN', 'SA', 'OM', 'QA', 'KW', 'BH'])],
            'currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'timezone:all'],
        ];
    }
}

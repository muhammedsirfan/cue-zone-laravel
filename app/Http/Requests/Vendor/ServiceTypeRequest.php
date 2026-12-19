<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Enums\FieldType;
use App\Http\Requests\BaseFormRequest;
use App\Support\Tenancy\VendorAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** A service type and its custom fields (the field builder). */
final class ServiceTypeRequest extends BaseFormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'item_identifier_label' => ['required', 'string', 'max:60'],
            'status' => ['required', 'boolean'],
            'fields' => ['array', 'max:60'],
            'fields.*.uuid' => ['nullable', 'string'],
            'fields.*.label' => ['required', 'string', 'max:120', 'not_in:Name,Phone,Email,name,phone,email'],
            'fields.*.type' => ['required', Rule::enum(FieldType::class)],
            'fields.*.is_required' => ['boolean'],
            'fields.*.is_public' => ['boolean'],
            'fields.*.options' => ['nullable', 'string', 'max:2000', 'required_if:fields.*.type,select,multiselect'],
            'fields.*.help' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fields.*.label.not_in' => 'Customer name, phone and email are already on every ticket.',
            'fields.*.options.required_if' => 'List the choices, one per line.',
        ];
    }
}

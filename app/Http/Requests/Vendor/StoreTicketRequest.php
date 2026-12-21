<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Enums\TicketPriority;
use App\Enums\VendorPermission;
use App\Http\Requests\BaseFormRequest;
use App\Models\ServiceType;
use App\Models\VendorCustomer;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\CustomFields;
use App\Support\Tickets\TicketItems;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Raising a ticket: the customer, the service type's fields and one or more items. */
final class StoreTicketRequest extends BaseFormRequest
{
    private ?ServiceType $serviceType = null;

    public function authorize(): bool
    {
        return VendorAccess::allows($this->user(), VendorPermission::TicketsCreate);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $context = app(VendorContext::class);
        $vendorId = $context->id();
        $type = $this->serviceType();
        // Email is needed for a new customer: status emails and the tracking link reach them through it.
        $known = filled($this->input('customer.phone'))
            && VendorCustomer::query()->where('phone', VendorCustomer::normalisePhone((string) $this->input('customer.phone')))->whereNotNull('email')->exists();

        return [
            'service_type_id' => ['required', 'string', Rule::exists('service_types', 'uuid')->where('vendor_id', $vendorId)->where('status', 1)],
            'customer.name' => ['required', 'string', 'max:120'],
            'customer.phone' => ['required', 'string', 'min:6', 'max:32'],
            'customer.email' => [$known ? 'nullable' : 'required', 'email', 'max:254'],
            'customer.preferred_language' => ['nullable', Rule::in(['en', 'ar', 'hi'])],
            'customer.recording_consent' => ['boolean'],
            'items' => ['required', 'array', 'min:1', 'max:'.TicketItems::MAX],
            ...TicketItems::rules('items.*'),
            // The first item says what is wrong; the others may leave it blank.
            'items.0.problem' => ['required', 'string', 'max:4000'],
            'intake_signature' => ['nullable', 'string', 'max:20000', 'regex:/^M[0-9ML ]+$/D'],
            'intake_note' => ['nullable', 'string', 'max:4000'],
            'assigned_to' => ['nullable', 'string', Rule::exists('users', 'uuid')->where('vendor_id', $vendorId)],
            'expected_delivery_on' => ['nullable', 'date', 'after_or_equal:'.now($context->vendor()?->timezone)->toDateString()],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'custom_fields' => ['nullable', 'array'],
            ...($type instanceof ServiceType ? CustomFields::rules($type) : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.0.problem.required' => 'Say what is wrong.',
            'expected_delivery_on.after_or_equal' => 'The promised date cannot be in the past.',
        ];
    }

    public function serviceType(): ?ServiceType
    {
        return $this->serviceType ??= ServiceType::query()->where('uuid', (string) $this->input('service_type_id'))->first();
    }
}

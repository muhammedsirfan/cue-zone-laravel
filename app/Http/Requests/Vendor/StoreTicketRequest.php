<?php

declare(strict_types=1);

namespace App\Http\Requests\Vendor;

use App\Enums\TicketPriority;
use App\Enums\VendorPermission;
use App\Http\Requests\BaseFormRequest;
use App\Models\ServiceTemplate;
use App\Support\Tenancy\VendorAccess;
use App\Support\Tenancy\VendorContext;
use App\Support\Tickets\TemplateForm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Raising a ticket: fixed customer fields plus the template's own fields. */
final class StoreTicketRequest extends BaseFormRequest
{
    private ?ServiceTemplate $template = null;

    public function authorize(): bool
    {
        return VendorAccess::allows($this->user(), VendorPermission::TicketsCreate);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $vendorId = app(VendorContext::class)->id();
        $template = $this->template();
        $hasDevice = filled($this->input('device_id'));

        return [
            'template_id' => ['required', 'string', Rule::exists('service_templates', 'uuid')->where('vendor_id', $vendorId)->where('status', 1)->whereNull('deleted_at')],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.phone' => ['required', 'string', 'min:6', 'max:32'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'device_id' => ['nullable', 'string', Rule::exists('service_devices', 'uuid')->where('vendor_id', $vendorId)->whereNull('deleted_at')],
            'problem' => ['required', 'string', 'max:2000'],
            'assigned_to' => ['nullable', 'string', Rule::exists('users', 'uuid')->where('vendor_id', $vendorId)],
            'expected_delivery_on' => ['nullable', 'date'],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'allow_second_open' => ['boolean'],
            ...($template instanceof ServiceTemplate ? TemplateForm::rules($template, withDeviceFields: ! $hasDevice) : []),
        ];
    }

    public function template(): ?ServiceTemplate
    {
        return $this->template ??= ServiceTemplate::query()->with('fields')->where('uuid', (string) $this->input('template_id'))->first();
    }
}

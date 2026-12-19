<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\PaymentMethod;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\VendorDetailsRules;
use App\Models\Plan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Vendor onboarding (SRS FR-SA-2): the vendor, its plan and its Vendor Admin. */
final class StoreVendorRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(ProjectEntity::Vendors->key(ActionEnum::Create));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...VendorDetailsRules::rules(),
            'plan_id' => ['required', 'string', Rule::exists('plans', 'uuid')->where('status', 1)->whereNull('deleted_at')],
            'offer_id' => ['nullable', 'string', Rule::exists('offers', 'uuid')->where('status', 1)->whereNull('deleted_at')
                ->where('plan_id', Plan::query()->where('uuid', (string) $this->input('plan_id'))->value('id'))],
            'starts_on' => ['required', 'date'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_password' => ['required', 'string', Password::default()],
            'first_payment' => ['boolean'],
            'payment_method' => ['nullable', 'required_if:first_payment,true', Rule::in(array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::manual()))],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ];
    }
}

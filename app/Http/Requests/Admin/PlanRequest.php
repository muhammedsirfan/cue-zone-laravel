<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\PlanFeature;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class PlanRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(ProjectEntity::Plans->key($this->isMethod('post') ? ActionEnum::Create : ActionEnum::Update));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $available = array_values(array_map(fn (PlanFeature $feature): string => $feature->value, array_filter(PlanFeature::cases(), fn (PlanFeature $feature): bool => $feature->isAvailable())));

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'currency' => ['required', 'string', Rule::in(['AED', 'INR', 'SAR', 'OMR', 'QAR', 'KWD', 'BHD', 'USD'])],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_roles' => ['required', 'integer', 'min:1', 'max:1000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'features' => ['array'],
            'features.*' => ['string', Rule::in($available)],
            'status' => ['required', 'boolean'],
        ];
    }
}

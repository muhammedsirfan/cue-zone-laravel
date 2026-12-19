<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\DiscountType;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class OfferRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(ProjectEntity::Offers->key($this->isMethod('post') ? ActionEnum::Create : ActionEnum::Update));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'string', Rule::exists('plans', 'uuid')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:120'],
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'value' => ['required', 'numeric', 'min:0', $this->input('discount_type') === DiscountType::Percent->value ? 'max:100' : 'max:9999999999'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'status' => ['required', 'boolean'],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\PaymentMethod;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class MarkPaidRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(ProjectEntity::Vendors->key(ActionEnum::Update));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::manual()))],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}

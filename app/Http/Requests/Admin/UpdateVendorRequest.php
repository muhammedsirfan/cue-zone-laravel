<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\VendorDetailsRules;
use Illuminate\Contracts\Validation\ValidationRule;

final class UpdateVendorRequest extends BaseFormRequest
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
            ...VendorDetailsRules::rules(),
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
        ];
    }
}

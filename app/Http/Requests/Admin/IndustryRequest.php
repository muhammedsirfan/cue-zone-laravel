<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ActionEnum;
use App\Enums\ProjectEntity;
use App\Http\Requests\BaseFormRequest;
use App\Models\Industry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class IndustryRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(ProjectEntity::Industries->key($this->isMethod('post') ? ActionEnum::Create : ActionEnum::Update));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $industry = $this->route('industry');

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('industries', 'name')->ignore($industry instanceof Industry ? $industry->id : null)],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'boolean'],
        ];
    }
}

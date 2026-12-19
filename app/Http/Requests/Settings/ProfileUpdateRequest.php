<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Http\Requests\BaseFormRequest;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final class ProfileUpdateRequest extends BaseFormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],

            'locale' => ['nullable', 'string', Rule::in(config('app.locales'))],

            'current_password' => [
                Rule::requiredIf(fn (): bool => mb_strtolower((string) $this->input('email')) !== $this->user()->email),
                'nullable',
                'string',
                'current_password',
            ],
        ];
    }
}

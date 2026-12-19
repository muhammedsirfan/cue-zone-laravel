<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;

final class ResetCustomerPasswordRequest extends BaseFormRequest
{
    use PasswordValidationRules;

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => $this->passwordRules(),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Http\Requests\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;

final class UpdateCustomerPasswordRequest extends BaseFormRequest
{
    use PasswordValidationRules;

    /**
     * `current_password:sanctum` names the guard on purpose: the default guard is
     * the session one, which has no user on a bearer-token request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:sanctum'],
            'password' => $this->passwordRules(),
        ];
    }
}

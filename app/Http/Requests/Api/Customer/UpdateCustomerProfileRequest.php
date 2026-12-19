<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Customer;

use App\Http\Requests\BaseFormRequest;
use App\Models\Customer;
use App\Support\Api\CurrentCustomer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * A partial update: only the fields that are sent are validated and applied, so
 * a client can PATCH one field without re-sending the rest.
 */
final class UpdateCustomerProfileRequest extends BaseFormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(Customer::class)->ignore(CurrentCustomer::of($this)->id),
            ],

            'current_password' => [
                Rule::requiredIf(fn (): bool => $this->filled('email') && mb_strtolower((string) $this->input('email')) !== CurrentCustomer::of($this)->email),
                'nullable',
                'string',
                'current_password:sanctum',
            ],
        ];
    }

    /**
     * Lowercase before validating, so `A@x.com` and `a@x.com` are one address to
     * the uniqueness check and the stored value.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(mb_trim($email))]);
        }
    }
}

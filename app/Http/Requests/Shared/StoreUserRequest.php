<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Http\Requests\Concerns\ExplainsEmailCollisions;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreUserRequest extends UserRequest
{
    use ExplainsEmailCollisions;

    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => [Rule::requiredIf(fn (): bool => ! $this->roleHasNoPassword()), 'nullable', 'string', Password::default()],
            'role' => ['required', 'string', $this->roleRule()],
        ];
    }
}

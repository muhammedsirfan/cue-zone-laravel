<?php

declare(strict_types=1);

namespace App\Http\Requests\Shared;

use App\Http\Requests\Concerns\ExplainsEmailCollisions;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UpdateUserRequest extends UserRequest
{
    use ExplainsEmailCollisions;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->targetUser());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($this->targetUser()->id)],
            'password' => [Rule::requiredIf(fn (): bool => $this->targetUser()->password === null && ! $this->roleHasNoPassword()), 'nullable', 'string', Password::default()],
            'role' => ['required', 'string', $this->roleRule()],
        ];
    }

    /**
     * The user being edited, resolved from the uuid route segment (the users
     * routes bind by uuid, not the numeric key).
     */
    public function targetUser(): User
    {
        return User::findByUuid($this->route('user'));
    }
}

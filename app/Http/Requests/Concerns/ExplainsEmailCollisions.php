<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Models\User;

/**
 * Say WHICH account holds the address a `unique:users,email` rule just rejected.
 *
 * The unique rule queries the table, so it sees soft-deleted rows — but the
 * users index does not. An operator re-creating an account for someone who left,
 * or onboarding a new person who inherited a shared address, was told "already
 * been taken" about a user they could not find anywhere in the dashboard, with
 * no way to tell a live collision from a departed one.
 *
 * The constraint itself is right and is deliberately left alone: the address is
 * still part of an employment record, and releasing it automatically on delete
 * would rewrite that record. `app:erase-user` is what releases it, once the
 * retention period for the record has actually expired.
 */
trait ExplainsEmailCollisions
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        if (! $this->emailBelongsToDeletedUser()) {
            return [];
        }

        return [
            'email.unique' => 'That address belongs to a deleted account. Erase that account with `app:erase-user` to release the address, or use a different one.',
        ];
    }

    private function emailBelongsToDeletedUser(): bool
    {
        $email = $this->input('email');

        if (! is_string($email) || $email === '') {
            return false;
        }

        return User::onlyTrashed()->where('email', $email)->exists();
    }
}

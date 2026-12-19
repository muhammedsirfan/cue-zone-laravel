<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Panel;
use App\Models\User;

/**
 * Delegated user management. The super-admin bypasses this via `Gate::before`.
 * Everyone else must be a delegator and may only manage users within their own
 * panel. The role a delegator assigns is validated in the user form requests
 * (it must be a role in the delegator's panel — panel-lock/de-escalation).
 *
 * Every method here is target-aware: the entity-level permission check in
 * `GateHelper` only answers "may this user touch users at all", so the
 * per-record rules below are what stop a delegator reaching across panels or
 * up the hierarchy.
 */
final class UserPolicy
{
    public function create(User $user): bool
    {
        return $user->canDelegate();
    }

    public function view(User $user, User $target): bool
    {
        return $user->canDelegate() && $this->isManageable($user, $target);
    }

    public function update(User $user, User $target): bool
    {
        return $user->canDelegate() && $this->isManageable($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return $user->canDelegate()
            && $user->id !== $target->id
            && $this->isManageable($user, $target);
    }

    /**
     * A delegator may only reach sub-users inside their own panel. Main users
     * (built-in role holders) are managed through their own persona module, and
     * the super-admin is never a target — mirroring the `index()` query, which
     * already hides both from the users table.
     */
    private function isManageable(User $user, User $target): bool
    {
        if ($target->isSuperAdmin() || $target->isMainUser()) {
            return false;
        }

        return $this->sharesPanel($user, $target);
    }

    private function sharesPanel(User $user, User $target): bool
    {
        return $user->panel() instanceof Panel && $target->panel() === $user->panel();
    }
}

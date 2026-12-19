<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Panel;
use App\Models\Role;
use App\Models\User;

/**
 * Delegated role management. The super-admin bypasses all of this via
 * `Gate::before` (see {@see \App\Providers\FoundationServiceProvider}). For everyone
 * else two invariants hold: they must be a delegator (their role is flagged
 * `can_delegate`) and they may only touch roles within their own panel
 * (panel-lock). The permission-subset (de-escalation) rule is enforced in the
 * role form requests, which have access to the submitted permission set.
 *
 * `view` exists so reads are panel-locked too: `GateHelper::read` only answers
 * "may this user read roles at all", which is panel-blind by construction.
 */
final class RolePolicy
{
    public function create(User $user): bool
    {
        return $user->canDelegate();
    }

    public function view(User $user, Role $role): bool
    {
        return ! $role->isSystem() && $user->canDelegate() && $this->sharesPanel($user, $role);
    }

    public function update(User $user, Role $role): bool
    {
        return ! $role->isSystem() && $user->canDelegate() && $this->sharesPanel($user, $role);
    }

    public function delete(User $user, Role $role): bool
    {
        return ! $role->isSystem() && $user->canDelegate() && $this->sharesPanel($user, $role);
    }

    private function sharesPanel(User $user, Role $role): bool
    {
        return $user->panel() instanceof Panel && $role->panel === $user->panel();
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SavedTableView;
use App\Models\User;

/**
 * A shared view is readable by the owner's panel, but changing or removing it is
 * the owner's alone. The super-admin bypass in `Gate::before` skips this model
 * (see FoundationServiceProvider), so even they cannot edit someone's view.
 */
final class SavedTableViewPolicy
{
    public function update(User $user, SavedTableView $view): bool
    {
        return $view->user_id === $user->id;
    }

    public function delete(User $user, SavedTableView $view): bool
    {
        return $view->user_id === $user->id;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Panel;
use App\Contracts\Role;

/**
 * The built-in role the foundation guarantees.
 *
 * `Admin` is the super-user, short-circuited in
 * {@see \App\Providers\FoundationServiceProvider} via `Gate::before`. Further
 * personas are the project's own — see {@see ProjectRole}.
 */
enum FoundationRole: string implements Role
{
    case Admin = 'admin';

    public function panel(): Panel
    {
        return FoundationPanel::Admin;
    }

    public function level(): int
    {
        return 100;
    }

    public function canDelegate(): bool
    {
        return true;
    }

    /**
     * @return list<string>|null
     */
    public function permissions(): ?array
    {
        // null: the super-admin holds everything.
        return null;
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Panel;
use App\Enums\Concerns\RoutesPanel;

/**
 * The panel the foundation guarantees. Every application has an admin surface;
 * further personas are the project's own — see {@see ProjectPanel}.
 */
enum FoundationPanel: string implements Panel
{
    use RoutesPanel;

    case Admin = 'admin';

    public function loginMethod(): LoginMethod
    {
        return config('project.security.admin_sign_in_code') === true ? LoginMethod::PasswordAndEmailCode : LoginMethod::Password;
    }
}

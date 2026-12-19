<?php

declare(strict_types=1);

namespace Tests\Fixtures\Enums;

use App\Contracts\Panel;
use App\Enums\Concerns\RoutesPanel;
use App\Enums\LoginMethod;

/**
 * Panels with the sign-in methods the shipped ones lack. Registered per test
 * through {@see \App\Support\Panels::registerForTests()}; both land on the
 * profile page because neither has a dashboard route.
 */
enum LoginPanel: string implements Panel
{
    use RoutesPanel;

    case CodeOnly = 'code-only';
    case PasswordThenCode = 'two-step';

    public function loginMethod(): LoginMethod
    {
        return match ($this) {
            self::CodeOnly => LoginMethod::EmailCode,
            self::PasswordThenCode => LoginMethod::PasswordAndEmailCode,
        };
    }

    public function loginRoute(): string
    {
        return match ($this) {
            self::CodeOnly => 'login.code',
            self::PasswordThenCode => 'login',
        };
    }

    public function home(): string
    {
        return 'profile.edit';
    }
}

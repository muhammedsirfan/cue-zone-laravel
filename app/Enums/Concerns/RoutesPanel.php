<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

use App\Enums\LoginMethod;

trait RoutesPanel
{
    public function home(): string
    {
        return $this->route('dashboard');
    }

    public function loginMethod(): LoginMethod
    {
        return LoginMethod::Password;
    }

    public function loginRoute(): string
    {
        return 'login';
    }

    public function route(string $suffix): string
    {
        return "{$this->value}.{$suffix}";
    }
}

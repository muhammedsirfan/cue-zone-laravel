<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

use App\Enums\ActionEnum;

trait HasPermissionKey
{
    public function key(ActionEnum $action): string
    {
        return "{$action->value}.{$this->value}";
    }
}

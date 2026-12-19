<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Entity;
use App\Enums\ProjectEntity;
use App\Traits\AuthorizesPlatformRecords;

final class IndustryPolicy
{
    use AuthorizesPlatformRecords;

    protected function entity(): Entity
    {
        return ProjectEntity::Industries;
    }
}

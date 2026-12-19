<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Contracts\HasEditablePermissions;
use App\Contracts\Panel;
use App\Contracts\Role;
use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;
use App\Enums\ProjectPanel;

enum EditableRoleFixture: string implements HasEditablePermissions, Role
{
    case Deputy = 'deputy-fixture';
    case Conservative = 'conservative-fixture';
    case Selective = 'selective-fixture';
    case Outpost = 'outpost-fixture';

    public function panel(): Panel
    {
        return $this === self::Outpost ? ProjectPanel::Vendor : FoundationPanel::Admin;
    }

    public function level(): int
    {
        return match ($this) {
            self::Deputy => 97,
            self::Conservative => 96,
            self::Selective => 93,
            self::Outpost => 94,
        };
    }

    public function canDelegate(): bool
    {
        return true;
    }

    public function permissions(): array
    {
        return [FoundationEntity::Audits->key(ActionEnum::Read)];
    }

    public function editablePermissions(): array
    {
        return [
            FoundationEntity::Dashboard->key(ActionEnum::Access),
            FoundationEntity::Settings->key(ActionEnum::Access),
        ];
    }

    public function defaultEditablePermissions(): array
    {
        return $this === self::Selective
            ? [FoundationEntity::Dashboard->key(ActionEnum::Access)]
            : $this->editablePermissions();
    }

    public function grantsNewEditablePermissions(): bool
    {
        return $this === self::Deputy;
    }
}

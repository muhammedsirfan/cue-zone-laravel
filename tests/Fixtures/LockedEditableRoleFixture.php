<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Contracts\HasEditablePermissions;
use App\Contracts\Panel;
use App\Contracts\Role;
use App\Enums\ActionEnum;
use App\Enums\FoundationEntity;
use App\Enums\FoundationPanel;

/**
 * Built-in roles that implement {@see HasEditablePermissions} yet have no
 * editable part: one lists nothing, one only non-delegatable names, and one
 * has a null fixed part (meaning "all permissions") so it can never be edited.
 */
enum LockedEditableRoleFixture: string implements HasEditablePermissions, Role
{
    case NothingEditable = 'nothing-editable-fixture';
    case ManagementOnly = 'management-only-fixture';
    case AllPermissions = 'all-permissions-fixture';

    public function panel(): Panel
    {
        return FoundationPanel::Admin;
    }

    public function level(): int
    {
        return match ($this) {
            self::NothingEditable => 95,
            self::ManagementOnly => 94,
            self::AllPermissions => 93,
        };
    }

    public function canDelegate(): bool
    {
        return true;
    }

    public function permissions(): ?array
    {
        if ($this === self::AllPermissions) {
            return null;
        }

        return [FoundationEntity::Audits->key(ActionEnum::Read)];
    }

    public function editablePermissions(): array
    {
        return match ($this) {
            self::NothingEditable => [],
            self::AllPermissions => [FoundationEntity::Settings->key(ActionEnum::Access)],
            self::ManagementOnly => [FoundationEntity::Roles->key(ActionEnum::Update)],
        };
    }

    public function defaultEditablePermissions(): array
    {
        return $this->editablePermissions();
    }

    public function grantsNewEditablePermissions(): bool
    {
        return true;
    }
}

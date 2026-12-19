<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Panel;
use App\Contracts\Role;

/**
 * Built-in roles this project defines, beyond the super-admin the foundation
 * ships. These are static: the dashboard only ever creates sub-roles beneath
 * them.
 *
 * Levels must stay distinct within a panel — impersonation compares them.
 */
enum ProjectRole: string implements Role
{
    /** The vendor's owner account, created by the Super Admin at onboarding (FR-SA-3). */
    case VendorAdmin = 'vendor-admin';

    /**
     * Every staff login of a vendor. What the person may do comes from their
     * vendor's own job role ({@see \App\Models\VendorRole}), kept per vendor.
     */
    case VendorStaff = 'vendor-staff';

    public function panel(): Panel
    {
        return match ($this) {
            self::VendorAdmin, self::VendorStaff => ProjectPanel::Vendor,
        };
    }

    public function level(): int
    {
        return match ($this) {
            self::VendorAdmin => 90,
            self::VendorStaff => 50,
        };
    }

    public function canDelegate(): bool
    {
        return match ($this) {
            self::VendorAdmin, self::VendorStaff => false,
        };
    }

    /**
     * @return list<string>|null
     */
    public function permissions(): ?array
    {
        return match ($this) {
            self::VendorAdmin => [
                FoundationEntity::Dashboard->key(ActionEnum::Access),
                FoundationEntity::Settings->key(ActionEnum::Access),
                ProjectEntity::Tickets->key(ActionEnum::Access),
                ProjectEntity::VendorSetup->key(ActionEnum::Manage),
            ],
            self::VendorStaff => [
                FoundationEntity::Dashboard->key(ActionEnum::Access),
                FoundationEntity::Settings->key(ActionEnum::Access),
                ProjectEntity::Tickets->key(ActionEnum::Access),
            ],
        };
    }
}

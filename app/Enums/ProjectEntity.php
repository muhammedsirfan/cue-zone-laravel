<?php

declare(strict_types=1);

namespace App\Enums;

use App\Contracts\Entity;
use App\Enums\Concerns\HasPermissionKey;

/**
 * Entities this project defines. Kept apart from `FoundationEntity` so
 * the project's own entities never mix with the starter's.
 *
 * Add a case per resource you expose, then:
 *   php artisan export:permissions
 *   php artisan db:seed --class=PermissionsSeeder
 */
enum ProjectEntity: string implements Entity
{
    use HasPermissionKey;

    case Industries = 'industries';
    case Plans = 'plans';
    case Offers = 'offers';
    case Vendors = 'vendors';
    case Tickets = 'tickets';
    case VendorSetup = 'vendor-setup';

    /**
     * @return list<ActionEnum>
     */
    public function actions(): array
    {
        return match ($this) {
            self::Tickets => [ActionEnum::Access],
            self::VendorSetup => [ActionEnum::Manage],
            default => ActionEnum::common(),
        };
    }

    /**
     * The name shown in the role form. Replace this fallback with a `match`
     * that labels every case you add.
     */
    public function label(): string
    {
        return match ($this) {
            self::Industries => 'Industries',
            self::Plans => 'Plans',
            self::Offers => 'Offers',
            self::Vendors => 'Vendors',
            self::Tickets => 'Tickets',
            self::VendorSetup => 'Shop setup',
        };
    }

    /**
     * The role form section for this entity. Map every case you add; entities
     * sharing a group are listed together.
     */
    public function group(): string
    {
        return match ($this) {
            self::Tickets, self::VendorSetup => 'Vendor App',
            default => 'Platform',
        };
    }

    /**
     * One sentence on what holding this entity's permissions allows. Fill it in
     * for every case you add.
     */
    public function description(): string
    {
        return match ($this) {
            self::Industries => 'Business types vendors are onboarded under.',
            self::Plans => 'Subscription plans and their monthly prices.',
            self::Offers => 'Time-boxed discounts on plans.',
            self::Vendors => 'Onboard vendors, record their payments and suspend them.',
            self::Tickets => 'Opens the Vendor App\'s ticket screens; what each person may do there comes from their vendor role.',
            self::VendorSetup => 'Branding, service templates, roles and staff of one vendor.',
        };
    }

    public function isDelegatable(): bool
    {
        // Platform administration: never handed to a sub-role.
        return false;
    }
}

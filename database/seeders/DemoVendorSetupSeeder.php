<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Vendor;
use App\Models\VendorRole;
use App\Support\Tenancy\VendorContext;
use App\Support\Tenancy\VendorStarterKit;
use Illuminate\Database\Seeder;

/**
 * Sample roles and the starter service type for every demo vendor, so tickets can be
 * raised and assigned straight after seeding. Real vendors create their own roles.
 */
final class DemoVendorSetupSeeder extends Seeder
{
    /** @var array<string, array{description: string, permissions: array<string, string>}> */
    private const array ROLES = [
        'Receptionist' => ['description' => 'Front desk: raises tickets, talks to customers, hands items back.', 'permissions' => [
            'tickets.view' => 'all', 'tickets.create' => 'all', 'tickets.update' => 'all', 'tickets.assign' => 'all', 'customers' => 'all', 'approval.record' => 'all', 'handover.record' => 'all',
        ]],
        'Technician' => ['description' => 'Works on the tickets assigned to them.', 'permissions' => [
            'tickets.view' => 'assigned', 'tickets.create' => 'none', 'tickets.update' => 'assigned', 'tickets.assign' => 'none', 'customers' => 'none',
            'inspection.record' => 'assigned', 'estimate.create' => 'assigned', 'repair.record' => 'assigned', 'test.record' => 'assigned',
        ]],
        'Manager' => ['description' => 'Runs the floor.', 'permissions' => [
            'tickets.view' => 'all', 'tickets.create' => 'all', 'tickets.update' => 'all', 'tickets.assign' => 'all', 'customers' => 'all', 'approval.record' => 'all', 'handover.record' => 'all', 'tickets.reopen' => 'all',
            'inspection.record' => 'all', 'estimate.create' => 'all', 'repair.record' => 'all', 'test.record' => 'all',
        ]],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        Vendor::query()->each(function (Vendor $vendor): void {
            VendorStarterKit::install($vendor);

            app(VendorContext::class)->run($vendor, function (): void {
                foreach (self::ROLES as $name => $role) {
                    VendorRole::query()->firstOrCreate(['name' => $name], $role);
                }
            });
        });
    }
}

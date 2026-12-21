<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\ServiceType;
use App\Models\Vendor;

/**
 * What a new shop starts with so it can raise a ticket on day one: a service
 * type for its industry with a few ticket fields. The item details (type,
 * brand, model, identifier) are on every ticket already. Installing twice adds
 * nothing.
 */
final class VendorStarterKit
{
    public static function install(Vendor $vendor): void
    {
        app(VendorContext::class)->run($vendor, function () use ($vendor): void {
            if (ServiceType::query()->exists()) {
                return;
            }

            [$key, $name, $description, $identifier, $fields] = self::typeFor($vendor->industry->name ?? '');
            $starter = $vendor->industry?->starter;
            if ($starter) {
                $key = 'initial_service';
                $name = $starter['name'];
                $identifier = $starter['identifier'];
                $description = $vendor->industry->description;
                $fields = $starter['fields'];
                $settings = \App\Models\VendorSetting::current();
                $settings->label_sizes = [[$starter['width'], $starter['height']]];
                $settings->save();
                $maxRoles = $vendor->subscription?->plan?->max_roles ?? 0;
                foreach (array_slice($starter['roles'], 0, $maxRoles) as $role) {
                    \App\Models\VendorRole::query()->create($role);
                }
            }
            $type = ServiceType::query()->create(['key' => $key, 'name' => $name, 'description' => $description, 'item_identifier_label' => $identifier]);

            foreach ($fields as $position => $field) {
                $type->fields()->create([...$field, 'position' => $position, 'options' => $field['options'] ?? null]);
            }
        });
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: list<array{label: string, key: string, type: string, is_required: bool, is_public?: bool, options?: list<string>}>}
     */
    private static function typeFor(string $industry): array
    {
        $industry = mb_strtolower($industry);

        return match (true) {
            str_contains($industry, 'vehicle') || str_contains($industry, 'car') || str_contains($industry, 'auto') => ['vehicle_service', 'Vehicle service', 'Cars and light vehicles.', 'Plate number', [
                ['label' => 'Odometer (km)', 'key' => 'odometer', 'type' => 'number', 'is_required' => true],
                ['label' => 'Fuel level', 'key' => 'fuel_level', 'type' => 'select', 'is_required' => false, 'options' => ['Empty', '1/4', '1/2', '3/4', 'Full']],
                ['label' => 'Work requested', 'key' => 'work_requested', 'type' => 'multiselect', 'is_required' => false, 'is_public' => true, 'options' => ['General service', 'Oil change', 'Brakes', 'AC', 'Tyres', 'Electrical', 'Body work']],
            ]],
            str_contains($industry, 'mobile') || str_contains($industry, 'phone') => ['mobile_repair', 'Mobile phone repair', 'Phones and tablets.', 'IMEI', [
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'is_required' => false, 'is_public' => true],
                ['label' => 'Screen lock code', 'key' => 'screen_lock', 'type' => 'text', 'is_required' => false],
            ]],
            str_contains($industry, 'appliance') => ['appliance_repair', 'Appliance repair', 'Washing machines, fridges, AC units and more.', 'Serial number', [
                ['label' => 'Service at', 'key' => 'service_at', 'type' => 'select', 'is_required' => false, 'is_public' => true, 'options' => ['Shop', 'Customer site']],
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'is_required' => false, 'is_public' => true],
            ]],
            default => ['laptop_repair', 'Laptop repair', 'Laptops, computers and electronics.', 'Serial number', [
                ['label' => 'Device password', 'key' => 'device_password', 'type' => 'text', 'is_required' => false],
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'is_required' => false, 'is_public' => true],
            ]],
        };
    }
}

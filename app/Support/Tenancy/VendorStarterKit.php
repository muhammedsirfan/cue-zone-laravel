<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\ServiceTemplate;
use App\Models\Vendor;

/**
 * What a new shop starts with so it can raise a ticket on day one: an intake
 * template for its industry. Roles and staff are left to the Vendor Admin to
 * create. Installing twice adds nothing.
 */
final class VendorStarterKit
{
    public static function install(Vendor $vendor): void
    {
        app(VendorContext::class)->run($vendor, function () use ($vendor): void {
            if (ServiceTemplate::query()->exists()) {
                return;
            }

            [$name, $description, $fields] = self::templateFor($vendor->industry->name ?? '');
            $template = ServiceTemplate::query()->create(['name' => $name, 'description' => $description]);

            foreach ($fields as $position => $field) {
                $template->fields()->create([...$field, 'position' => $position, 'options' => $field['options'] ?? null]);
            }
        });
    }

    /**
     * @return array{0: string, 1: string, 2: list<array{label: string, key: string, type: string, scope: string, is_required: bool, options?: list<string>}>}
     */
    private static function templateFor(string $industry): array
    {
        $industry = mb_strtolower($industry);

        return match (true) {
            str_contains($industry, 'vehicle') || str_contains($industry, 'car') || str_contains($industry, 'auto') => ['Vehicle service', 'Cars and light vehicles.', [
                ['label' => 'Make', 'key' => 'make', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'Model', 'key' => 'model', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'Registration number', 'key' => 'registration', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'Year', 'key' => 'year', 'type' => 'number', 'scope' => 'device', 'is_required' => false],
                ['label' => 'Odometer (km)', 'key' => 'odometer', 'type' => 'number', 'scope' => 'visit', 'is_required' => true],
                ['label' => 'Fuel level', 'key' => 'fuel_level', 'type' => 'select', 'scope' => 'visit', 'is_required' => false, 'options' => ['Empty', '1/4', '1/2', '3/4', 'Full']],
                ['label' => 'Service type', 'key' => 'service_type', 'type' => 'multiselect', 'scope' => 'visit', 'is_required' => false, 'options' => ['General service', 'Oil change', 'Brakes', 'AC', 'Tyres', 'Electrical', 'Body work']],
            ]],
            str_contains($industry, 'mobile') || str_contains($industry, 'phone') => ['Mobile phone repair', 'Phones and tablets.', [
                ['label' => 'Brand', 'key' => 'brand', 'type' => 'select', 'scope' => 'device', 'is_required' => true, 'options' => ['Apple', 'Samsung', 'Xiaomi', 'Huawei', 'OnePlus', 'Oppo', 'Other']],
                ['label' => 'Model', 'key' => 'model', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'IMEI', 'key' => 'imei', 'type' => 'text', 'scope' => 'device', 'is_required' => false],
                ['label' => 'Accessories received', 'key' => 'accessories', 'type' => 'multiselect', 'scope' => 'visit', 'is_required' => false, 'options' => ['Charger', 'Cable', 'Case', 'SIM card', 'Memory card']],
                ['label' => 'Condition on arrival', 'key' => 'condition', 'type' => 'textarea', 'scope' => 'visit', 'is_required' => false],
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'scope' => 'visit', 'is_required' => false],
            ]],
            str_contains($industry, 'appliance') => ['Appliance repair', 'Washing machines, fridges, AC units and more.', [
                ['label' => 'Appliance type', 'key' => 'appliance_type', 'type' => 'select', 'scope' => 'device', 'is_required' => true, 'options' => ['Washing machine', 'Refrigerator', 'Air conditioner', 'Microwave', 'Dishwasher', 'Other']],
                ['label' => 'Brand', 'key' => 'brand', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'Model', 'key' => 'model', 'type' => 'text', 'scope' => 'device', 'is_required' => false],
                ['label' => 'Service at', 'key' => 'service_at', 'type' => 'select', 'scope' => 'visit', 'is_required' => false, 'options' => ['Shop', 'Customer site']],
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'scope' => 'visit', 'is_required' => false],
            ]],
            default => ['Laptop Repair', 'Laptops, computers and electronics.', [
                ['label' => 'Brand', 'key' => 'brand', 'type' => 'select', 'scope' => 'device', 'is_required' => true, 'options' => ['Dell', 'HP', 'Lenovo', 'Apple', 'Asus', 'Other']],
                ['label' => 'Model', 'key' => 'model', 'type' => 'text', 'scope' => 'device', 'is_required' => true],
                ['label' => 'Serial number', 'key' => 'serial', 'type' => 'text', 'scope' => 'device', 'is_required' => false],
                ['label' => 'Accessories received', 'key' => 'accessories', 'type' => 'multiselect', 'scope' => 'visit', 'is_required' => false, 'options' => ['Charger', 'Bag', 'Mouse', 'Battery']],
                ['label' => 'Device password', 'key' => 'device_password', 'type' => 'text', 'scope' => 'visit', 'is_required' => false],
                ['label' => 'Under warranty', 'key' => 'under_warranty', 'type' => 'checkbox', 'scope' => 'visit', 'is_required' => false],
            ]],
        };
    }
}

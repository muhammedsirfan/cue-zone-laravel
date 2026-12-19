<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * This project's seeders. {@see FoundationSeeder} brings the permission set,
 * the built-in roles and the super-admin; add your own below it.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            FoundationSeeder::class,
            PlatformSeeder::class,
            DemoVendorSeeder::class,
            DemoVendorSetupSeeder::class,
        ]);
    }
}

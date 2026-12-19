<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Everything the foundation needs in a usable database: the permission set, the
 * built-in roles, and the super-admin.
 *
 * Kept separate from {@see DatabaseSeeder} so a project owns its own seeder list
 * without having to remember these.
 */
final class FoundationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            PermissionsSeeder::class,
        ]);
    }
}

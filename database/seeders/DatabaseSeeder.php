<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Central database seeder (ADR-0002). Tenant data is seeded per tenant by
 * `php artisan tenant:create` (TenantBaselineSeeder, optional --sample demo data).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PlatformRegistrySeeder::class,
            PlatformUserSeeder::class,
        ]);
    }
}

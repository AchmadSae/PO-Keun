<?php

namespace Database\Seeders\Tenant;

use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Baseline for every new tenant database (PRD §12.2 step 5): permissions, roles and
 * payment settings. Store/loyalty setting defaults come from tenant migrations.
 * Idempotent — safe to re-run on resume.
 */
class TenantBaselineSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            PaymentSettingSeeder::class,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

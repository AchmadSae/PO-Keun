<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * P5-06 (ADR-0003): a new capability code, so it needs a registry migration (not just the
 * seeder) for platforms already provisioned before this phase.
 */
return new class extends Migration
{
    private const CODE = 'retail.reports.view';

    public function up(): void
    {
        $capabilityId = DB::table('capabilities')->where('code', self::CODE)->value('id');

        if (! $capabilityId) {
            $capabilityId = DB::table('capabilities')->insertGetId([
                'code' => self::CODE,
                'name' => 'SKU/varian/margin/retur report',
                'vertical' => 'retail',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $retailProfileId = DB::table('business_profiles')->where('code', 'retail_store')->value('id');

        if ($retailProfileId) {
            DB::table('profile_capabilities')->updateOrInsert(
                ['business_profile_id' => $retailProfileId, 'capability_id' => $capabilityId],
                ['default_enabled' => true]
            );
        }

        foreach (DB::table('plans')->pluck('id') as $planId) {
            DB::table('plan_capabilities')->updateOrInsert(
                ['plan_id' => $planId, 'capability_id' => $capabilityId],
                []
            );
        }
    }

    public function down(): void
    {
        $capabilityId = DB::table('capabilities')->where('code', self::CODE)->value('id');

        if ($capabilityId) {
            DB::table('plan_capabilities')->where('capability_id', $capabilityId)->delete();
            DB::table('profile_capabilities')->where('capability_id', $capabilityId)->delete();
            DB::table('capabilities')->where('id', $capabilityId)->delete();
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P3-01 (ADR-0003):
 *  - capability codes take the approved form <vertical>.<module>.<action>;
 *  - tenants.business_profile becomes a real column (copy of the tenant DB assignment,
 *    so the platform overview never opens a tenant database). It used to live in `data`.
 */
return new class extends Migration
{
    public const RENAMES = [
        'core.catalog' => 'core.catalog.manage',
        'core.pos' => 'core.pos.checkout',
        'core.inventory' => 'core.inventory.manage',
        'core.purchasing' => 'core.purchasing.manage',
        'core.customer' => 'core.customer.manage',
        'core.returns' => 'core.returns.manage',
        'core.reports' => 'core.reports.view',
        'fnb.table' => 'fnb.table.manage',
        'fnb.qr_order' => 'fnb.qr_order.checkout',
        'fnb.queue' => 'fnb.queue.manage',
        'fnb.kitchen' => 'fnb.kitchen.manage',
        'fnb.modifier' => 'fnb.modifier.manage',
        'fnb.reservation' => 'fnb.reservation.manage',
        'retail.barcode' => 'retail.barcode.scan',
        'retail.variant' => 'retail.variant.manage',
        'retail.uom' => 'retail.uom.manage',
        'retail.stock_transfer' => 'retail.stock_transfer.manage',
        'retail.exchange' => 'retail.exchange.manage',
        'retail.traceability' => 'retail.traceability.manage',
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $old => $new) {
            DB::table('capabilities')->where('code', $old)->update(['code' => $new]);
        }

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('business_profile', 64)->nullable()->after('tier');
        });

        DB::statement("update tenants set business_profile = data->>'business_profile', data = data::jsonb - 'business_profile' where data->>'business_profile' is not null");
    }

    public function down(): void
    {
        DB::statement("update tenants set data = coalesce(data::jsonb, '{}'::jsonb) || jsonb_build_object('business_profile', business_profile) where business_profile is not null");

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('business_profile');
        });

        foreach (self::RENAMES as $old => $new) {
            DB::table('capabilities')->where('code', $new)->update(['code' => $old]);
        }
    }
};

<?php

namespace Database\Seeders;

use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Capability;
use App\Domain\Platform\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Central registry baseline: business profiles, capability codes (PRD §3.3) and
 * starter plans. Data only — capability resolution belongs to ADR-0003.
 */
class PlatformRegistrySeeder extends Seeder
{
    /** code => [name, vertical, profiles that enable it by default] */
    private const CAPABILITIES = [
        'core.catalog' => ['Catalog/category/product', 'core', ['fnb', 'retail_store']],
        'core.pos' => ['Cart/checkout/payment/receipt', 'core', ['fnb', 'retail_store']],
        'core.inventory' => ['Inventory/stock mutation/opname', 'core', ['fnb', 'retail_store']],
        'core.purchasing' => ['Purchasing/supplier/receiving', 'core', ['fnb', 'retail_store']],
        'core.customer' => ['Customer/history/loyalty', 'core', ['fnb', 'retail_store']],
        'core.returns' => ['Return/refund', 'core', ['fnb', 'retail_store']],
        'core.reports' => ['Reports/profit/audit', 'core', ['fnb', 'retail_store']],
        'fnb.table' => ['Table/table session', 'fnb', ['fnb']],
        'fnb.qr_order' => ['QR self-order', 'fnb', ['fnb']],
        'fnb.queue' => ['Queue/order number/display', 'fnb', ['fnb']],
        'fnb.kitchen' => ['Kitchen/KDS', 'fnb', ['fnb']],
        'fnb.modifier' => ['Modifier/add-on', 'fnb', ['fnb']],
        'fnb.reservation' => ['Reservation/pre-order', 'fnb', ['fnb']],
        'retail.barcode' => ['SKU/barcode-first checkout', 'retail', ['retail_store']],
        'retail.variant' => ['Product variant/attribute', 'retail', ['retail_store']],
        'retail.uom' => ['UOM/conversion', 'retail', ['retail_store']],
        'retail.stock_transfer' => ['Stock transfer antar outlet', 'retail', ['retail_store']],
        'retail.exchange' => ['Return/exchange retail', 'retail', ['retail_store']],
        'retail.traceability' => ['Serial/batch/expiry/warranty', 'retail', []],
    ];

    public function run(): void
    {
        $profiles = [
            'fnb' => BusinessProfile::updateOrCreate(['code' => 'fnb'], ['name' => 'F&B', 'version' => '1', 'active' => true]),
            'retail_store' => BusinessProfile::updateOrCreate(['code' => 'retail_store'], ['name' => 'Retail/Store', 'version' => '1', 'active' => true]),
        ];

        $capabilities = [];
        foreach (self::CAPABILITIES as $code => [$name, $vertical, $defaultProfiles]) {
            $capabilities[$code] = Capability::updateOrCreate(['code' => $code], ['name' => $name, 'vertical' => $vertical, 'active' => true]);

            foreach ($defaultProfiles as $profileCode) {
                $profiles[$profileCode]->capabilities()->syncWithoutDetaching([$capabilities[$code]->id => ['default_enabled' => true]]);
            }
        }

        $plans = [
            'starter' => ['Starter', 0, ['outlets' => 1, 'users' => 3]],
            'growth' => ['Growth', 0, ['outlets' => 5, 'users' => 25]],
        ];

        foreach ($plans as $code => [$name, $price, $limits]) {
            $plan = Plan::updateOrCreate(['code' => $code], [
                'name' => $name,
                'price' => $price, // placeholder: pricing is decided with Phase 6 (subscription)
                'interval' => 'month',
                'limits' => $limits,
                'supported_verticals' => ['fnb', 'retail_store'],
                'active' => true,
            ]);

            $plan->capabilities()->syncWithoutDetaching(collect($capabilities)->pluck('id')->all());
        }
    }
}

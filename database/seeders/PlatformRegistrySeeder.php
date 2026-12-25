<?php

namespace Database\Seeders;

use App\Domain\Platform\Models\BusinessProfile;
use App\Domain\Platform\Models\Capability;
use App\Domain\Platform\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * Central registry baseline: business profiles, capability codes (PRD §3.3) and
 * starter plans. Data only: CapabilityResolver (app/Domain/Platform/Capabilities) reads it.
 */
class PlatformRegistrySeeder extends Seeder
{
    /** code (<vertical>.<module>.<action>, ADR-0003) => [name, vertical, profiles that enable it by default] */
    private const CAPABILITIES = [
        'core.catalog.manage' => ['Catalog/category/product', 'core', ['fnb', 'retail_store']],
        'core.pos.checkout' => ['Cart/checkout/payment/receipt', 'core', ['fnb', 'retail_store']],
        'core.inventory.manage' => ['Inventory/stock mutation/opname', 'core', ['fnb', 'retail_store']],
        'core.purchasing.manage' => ['Purchasing/supplier/receiving', 'core', ['fnb', 'retail_store']],
        'core.customer.manage' => ['Customer/history/loyalty', 'core', ['fnb', 'retail_store']],
        'core.returns.manage' => ['Return/refund', 'core', ['fnb', 'retail_store']],
        'core.reports.view' => ['Reports/profit/audit', 'core', ['fnb', 'retail_store']],
        'core.outlet.manage' => ['Outlet/outlet access', 'core', ['fnb', 'retail_store']],
        'fnb.table.manage' => ['Table/table session', 'fnb', ['fnb']],
        'fnb.qr_order.checkout' => ['QR self-order', 'fnb', ['fnb']],
        'fnb.queue.manage' => ['Queue/order number/display', 'fnb', ['fnb']],
        'fnb.kitchen.manage' => ['Kitchen/KDS', 'fnb', ['fnb']],
        'fnb.modifier.manage' => ['Modifier/add-on', 'fnb', ['fnb']],
        'fnb.reservation.manage' => ['Reservation/pre-order', 'fnb', ['fnb']],
        'retail.barcode.scan' => ['SKU/barcode-first checkout', 'retail', ['retail_store']],
        'retail.variant.manage' => ['Product variant/attribute', 'retail', ['retail_store']],
        'retail.uom.manage' => ['UOM/conversion', 'retail', ['retail_store']],
        'retail.stock_transfer.manage' => ['Stock transfer antar outlet', 'retail', ['retail_store']],
        'retail.exchange.manage' => ['Return/exchange retail', 'retail', ['retail_store']],
        'retail.traceability.manage' => ['Serial/batch/expiry/warranty', 'retail', []],
        'retail.reports.view' => ['SKU/varian/margin/retur report', 'retail', ['retail_store']],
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

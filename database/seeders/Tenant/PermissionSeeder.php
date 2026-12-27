<?php

namespace Database\Seeders\Tenant;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $create = fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);

        // dashboard permissions
        $create('dashboard-access');

        // users permissions
        $create('users-access');
        $create('users-create');
        $create('users-update');
        $create('users-delete');

        // roles permissions
        $create('roles-access');
        $create('roles-create');
        $create('roles-update');
        $create('roles-delete');

        // permissions permissions
        $create('permissions-access');
        $create('permissions-create');
        $create('permissions-update');
        $create('permissions-delete');

        // permission categories
        $create('categories-access');
        $create('categories-create');
        $create('categories-edit');
        $create('categories-delete');

        // permission products
        $create('products-access');
        $create('products-create');
        $create('products-edit');
        $create('products-delete');
        $create('pricing-rules-access');
        $create('pricing-rules-create');
        $create('pricing-rules-update');
        $create('pricing-rules-delete');

        // permission price lists (P5-02)
        $create('price-lists-access');
        $create('price-lists-edit');

        // permission modifiers (P4-02)
        $create('modifiers-access');
        $create('modifiers-create');
        $create('modifiers-update');
        $create('modifiers-delete');

        // permission customers
        $create('customers-access');
        $create('customers-create');
        $create('customers-edit');
        $create('customers-delete');
        $create('customer-vouchers-access');
        $create('customer-vouchers-create');
        $create('customer-vouchers-update');
        $create('customer-vouchers-delete');
        $create('customer-segments-access');
        $create('customer-segments-create');
        $create('customer-segments-update');
        $create('customer-segments-delete');
        $create('crm-campaigns-access');
        $create('crm-campaigns-create');
        $create('crm-campaigns-update');
        $create('crm-campaigns-delete');
        $create('crm-reminders-access');

        // permission transactions
        $create('transactions-access');
        $create('transactions-confirm-payment');

        // permission receivables & payables
        $create('receivables-access');
        $create('receivables-pay');
        $create('payables-access');
        $create('payables-pay');
        $create('suppliers-access');

        // permission reports
        $create('reports-access');
        $create('profits-access');

        // payment settings
        $create('payment-settings-access');
        $create('payment-settings-update');

        // store profile, loyalty and sales target settings (P6-09)
        $create('settings-access');
        $create('settings-update');

        // stock opnames
        $create('stock-opnames-access');
        $create('stock-opnames-create');
        $create('stock-opnames-finalize');
        $create('stock-mutations-access');

        // sales returns
        $create('sales-returns-access');
        $create('sales-returns-create');
        $create('sales-returns-complete');

        // outlets (ADR-0004)
        $create('outlets-access');
        $create('outlets-create');
        $create('outlets-update');
        $create('outlets-delete');

        // cashier shifts
        $create('cashier-shifts-access');
        $create('cashier-shifts-open');
        $create('cashier-shifts-close');
        $create('cashier-shifts-force-close');

        // audit logs
        $create('audit-logs-access');

        // kitchen screen (P4-05)
        $create('kitchen-access');

        // F&B tables and QR codes (P6-11)
        $create('tables-access');
        $create('tables-create');
        $create('tables-update');

        // reservations (P4-06)
        $create('reservations-access');
        $create('reservations-create');
        $create('reservations-update');

        // purchase orders
        $create('purchase-orders-access');
        $create('purchase-orders-create');
        $create('purchase-orders-update');
        $create('purchase-orders-delete');

        // goods receivings
        $create('goods-receivings-access');
        $create('goods-receivings-create');

        // supplier returns
        $create('supplier-returns-access');
        $create('supplier-returns-create');
        $create('supplier-returns-update');

        // stock transfers (P5-03)
        $create('stock-transfers-access');
        $create('stock-transfers-create');
        $create('stock-transfers-send');
        $create('stock-transfers-receive');
        $create('stock-transfers-cancel');

        // product batches & expiry (P5-05)
        $create('product-batches-access');

        // retail report (P5-06)
        $create('retail-reports-access');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

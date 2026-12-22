<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-04: cash a cashier collects when an exchange's replacement items are worth more than
 * the returned items, so a shift's expected cash (CashierShiftService::calculateSummary)
 * accounts for it alongside cash sales and cash refunds.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->bigInteger('extra_payment_total')->default(0)->after('non_cash_refund_total');
        });
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->dropColumn('extra_payment_total');
        });
    }
};

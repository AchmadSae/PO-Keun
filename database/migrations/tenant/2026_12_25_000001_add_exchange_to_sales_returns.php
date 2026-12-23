<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-04: the exchange return type (retail_store profile only, enforced in
 * SalesReturnService). An exchange return carries its own line items (what the
 * customer takes instead) alongside the usual returned items.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table) {
            $table->bigInteger('total_exchange_amount')->default(0)->after('total_return_amount');
            $table->bigInteger('extra_payment_amount')->default(0)->after('total_exchange_amount');
        });

        Schema::create('sales_return_exchange_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->integer('qty');
            $table->bigInteger('unit_price');
            $table->bigInteger('subtotal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_return_exchange_items');

        Schema::table('sales_returns', function (Blueprint $table) {
            $table->dropColumn(['total_exchange_amount', 'extra_payment_amount']);
        });
    }
};

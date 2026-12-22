<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-02 (ADR-0001): optional alternate selling units for a Retail product (e.g. "Dus" = 12 "Pcs"),
 * owned by Retail (`retail_*` table). A product's base unit is unchanged by this migration — it
 * keeps selling at its own/outlet price exactly as before; a row here is an ADDITIONAL way to sell
 * the same base stock, with its own name, conversion factor and price. Only a product without
 * variants may carry units (ProductUnitService enforces this; a product with variants is not
 * directly sellable at all, per P5-01). The cart/checkout columns added here let Core carry a
 * sold unit without importing Retail (App\Domain\Shared\Catalog\UnitLookup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retail_product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('conversion_factor');
            $table->bigInteger('sell_price')->default(0);
            $table->string('barcode')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'name']);
            $table->unique('barcode');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->foreignId('product_unit_id')->nullable()->after('product_variant_id')
                ->constrained('retail_product_units')->nullOnDelete();
        });

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->foreignId('product_unit_id')->nullable()->after('product_variant_id')
                ->constrained('retail_product_units')->nullOnDelete();
            $table->string('unit_label')->nullable()->after('variant_label');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
            $table->dropColumn('unit_label');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
        });

        Schema::dropIfExists('retail_product_units');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-01 (ADR-0001): Retail product variants, owned by Retail (`retail_*` tables, Core never
 * reads or writes them directly). Once a product has at least one variant, the product's own
 * price/stock are no longer used for selling; the cart/checkout columns added here let Core
 * carry a sold variant without importing Retail (App\Domain\Shared\Catalog\VariantLookup).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retail_product_attributes', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();

            $table->unique('name');
        });

        Schema::create('retail_product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('sku')->nullable();
            $table->string('barcode')->nullable();
            $table->bigInteger('buy_price')->default(0);
            $table->bigInteger('sell_price')->default(0);
            $table->integer('stock')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique('sku');
            $table->unique('barcode');
            $table->index('product_id');
        });

        Schema::create('retail_product_variant_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('retail_product_variants')->cascadeOnDelete();
            $table->foreignId('product_attribute_id')->constrained('retail_product_attributes')->restrictOnDelete();
            $table->string('value');

            $table->unique(['product_variant_id', 'product_attribute_id']);
        });

        Schema::create('retail_product_variant_outlet_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_variant_id')->constrained('retail_product_variants')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $table->integer('stock')->default(0);
            $table->bigInteger('sell_price')->nullable();
            $table->boolean('available')->default(true);
            $table->timestamps();

            $table->unique(['product_variant_id', 'outlet_id']);
        });

        Schema::create('retail_product_variant_stock_mutations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained('retail_product_variants')->restrictOnDelete();
            $table->string('reference_type', 40);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('mutation_type', 20);
            $table->integer('qty');
            $table->integer('stock_before');
            $table->integer('stock_after');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_variant_id', 'created_at']);
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')
                ->constrained('retail_product_variants')->nullOnDelete();
        });

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')
                ->constrained('retail_product_variants')->nullOnDelete();
            $table->string('variant_label')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_variant_id');
            $table->dropColumn('variant_label');
        });

        Schema::table('carts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_variant_id');
        });

        Schema::dropIfExists('retail_product_variant_stock_mutations');
        Schema::dropIfExists('retail_product_variant_outlet_settings');
        Schema::dropIfExists('retail_product_variant_values');
        Schema::dropIfExists('retail_product_variants');
        Schema::dropIfExists('retail_product_attributes');
    }
};

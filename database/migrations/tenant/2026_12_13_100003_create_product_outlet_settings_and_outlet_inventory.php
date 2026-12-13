<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0004: stock and price per outlet.
 *
 * product_outlet_settings holds each product's stock (and an optional price override and
 * availability) per outlet. products.stock stays as the tenant-wide total, kept in step by
 * StockMutationService. Existing stock moves to the default outlet. The stock ledger and the
 * inventory documents get an outlet; pricing rules may be limited to one outlet (null = all).
 */
return new class extends Migration
{
    private const DOCUMENT_TABLES = ['stock_mutations', 'stock_opnames', 'goods_receivings', 'supplier_returns'];

    public function up(): void
    {
        Schema::create('product_outlet_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $table->integer('stock')->default(0);
            $table->unsignedBigInteger('sell_price')->nullable();
            $table->boolean('available')->default(true);
            $table->timestamps();
            $table->unique(['product_id', 'outlet_id']);
            $table->index(['outlet_id', 'stock']);
        });

        foreach (self::DOCUMENT_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('outlet_id')->nullable()->constrained()->restrictOnDelete();
                $table->index(['outlet_id', 'created_at']);
            });
        }

        Schema::table('pricing_rules', function (Blueprint $table) {
            $table->foreignId('outlet_id')->nullable()->constrained()->cascadeOnDelete();
        });

        $defaultId = DB::table('outlets')->where('is_default', true)->value('id');

        DB::statement(
            'INSERT INTO product_outlet_settings (product_id, outlet_id, stock, available, created_at, updated_at)
             SELECT id, ?, stock, true, now(), now() FROM products',
            [$defaultId]
        );

        foreach (self::DOCUMENT_TABLES as $tableName) {
            DB::table($tableName)->whereNull('outlet_id')->update(['outlet_id' => $defaultId]);
        }
    }

    public function down(): void
    {
        Schema::table('pricing_rules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outlet_id');
        });

        foreach (self::DOCUMENT_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('outlet_id');
            });
        }

        Schema::dropIfExists('product_outlet_settings');
    }
};

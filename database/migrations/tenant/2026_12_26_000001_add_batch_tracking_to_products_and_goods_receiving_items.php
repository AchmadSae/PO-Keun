<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P5-05: batch/lot + expiry tracking is metadata only, captured at goods-receiving time.
 * Stock stays a single number per outlet as before; there is no separate per-batch
 * quantity ledger and checkout is unaffected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('requires_batch_tracking')->default(false)->after('stock');
        });

        Schema::table('goods_receiving_items', function (Blueprint $table) {
            $table->string('batch_number', 100)->nullable()->after('notes');
            $table->date('expiry_date')->nullable()->after('batch_number');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receiving_items', function (Blueprint $table) {
            $table->dropColumn(['batch_number', 'expiry_date']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('requires_batch_tracking');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P7-07.2: what an F&B cashier adds to an order. F&B facts stay in F&B tables (ADR-0005); the Core
 * cart, transaction and line never read them, they go through Shared\Sales contracts.
 *
 * - fnb_cart_lines: chosen modifiers and note of a cart line; gone when the line is removed or sold.
 * - fnb_cart_orders: order type and table of a cart. `hold_id` '' is the active cart (not null, so
 *   the unique index allows one active order per cashier and outlet).
 * - fnb_transaction_detail_notes: the note as sold (modifiers are in transaction_detail_modifiers).
 * - fnb_transaction_snapshots.order_type; table_name is empty for an order without a table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fnb_cart_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->unique()->constrained('carts')->cascadeOnDelete();
            $table->jsonb('modifiers');
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('fnb_cart_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('hold_id')->default('');
            $table->string('order_type', 20);
            $table->foreignId('table_id')->nullable()->constrained('tables')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cashier_id', 'outlet_id', 'hold_id']);
        });

        Schema::create('fnb_transaction_detail_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_detail_id')->unique()->constrained('transaction_details')->cascadeOnDelete();
            $table->string('note', 200);
            $table->timestamps();
        });

        Schema::table('fnb_transaction_snapshots', function (Blueprint $table) {
            $table->string('order_type', 20)->nullable();
            $table->string('table_name')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('fnb_transaction_snapshots')->whereNull('table_name')->update(['table_name' => '-']);

        Schema::table('fnb_transaction_snapshots', function (Blueprint $table) {
            $table->dropColumn('order_type');
            $table->string('table_name')->nullable(false)->change();
        });

        Schema::dropIfExists('fnb_transaction_detail_notes');
        Schema::dropIfExists('fnb_cart_orders');
        Schema::dropIfExists('fnb_cart_lines');
    }
};

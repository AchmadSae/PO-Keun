<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0005 (P3-03): transactions keep what they were sold as.
 *
 * Core, vertical-neutral:
 * - transactions.business_profile: effective profile of the outlet at checkout (report filter, ADR-0004).
 * - transaction_details.product_title/sku/barcode: the product as it was when the line was created.
 *
 * F&B, typed child records of a transaction (Core never reads them):
 * - fnb_transaction_snapshots: table and session of a QR order; `display` jsonb is for display only.
 * - fnb_order_queues: the order queue, numbered per outlet per day (screens come in Phase 4).
 * Payment stays one aggregate on transactions; split bill is a later extension.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('business_profile', 40)->nullable();
            $table->index(['business_profile', 'created_at']);
        });

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->string('product_title')->nullable();
            $table->string('product_sku')->nullable();
            $table->string('product_barcode')->nullable();
        });

        DB::statement('UPDATE transaction_details d SET product_title = p.title, product_sku = p.sku, product_barcode = p.barcode
                       FROM products p WHERE d.product_id = p.id AND d.product_title IS NULL');

        Schema::create('fnb_transaction_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('tables')->nullOnDelete();
            $table->foreignId('table_session_id')->nullable()->constrained('table_sessions')->nullOnDelete();
            $table->string('table_name');
            $table->jsonb('display')->nullable();
            $table->timestamps();

            $table->index('table_session_id');
        });

        Schema::create('fnb_order_queues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $table->date('queue_date');
            $table->unsignedInteger('queue_number');
            $table->string('status', 20)->default('queued');
            $table->timestamps();

            $table->unique(['outlet_id', 'queue_date', 'queue_number']);
            $table->index(['outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_order_queues');
        Schema::dropIfExists('fnb_transaction_snapshots');

        Schema::table('transaction_details', function (Blueprint $table) {
            $table->dropColumn(['product_title', 'product_sku', 'product_barcode']);
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['business_profile', 'created_at']);
            $table->dropColumn('business_profile');
        });
    }
};

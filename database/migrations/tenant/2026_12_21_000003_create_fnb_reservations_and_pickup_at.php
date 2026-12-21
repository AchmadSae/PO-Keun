<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P4-06 (#39): table reservations, and a pickup time on an order queue row (pre-order).
 *
 * - fnb_reservations: a booking of one table for a time window (reserved_at + duration_minutes).
 *   Two active (booked|seated) reservations on the same table must not overlap in time
 *   (ReservationService checks this inside a transaction that locks the table row first).
 * - fnb_order_queues.pickup_at: set when a QR order is a pre-order; null for an order placed
 *   to be made right away. The kitchen and public queue screens hide a row whose pickup_at is
 *   still in the future (KitchenQueueService, QueueDisplayService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fnb_order_queues', function (Blueprint $table) {
            $table->timestamp('pickup_at')->nullable()->after('status');
        });

        Schema::create('fnb_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained()->restrictOnDelete();
            $table->foreignId('table_id')->constrained('tables')->restrictOnDelete();
            $table->string('customer_name');
            $table->string('phone', 30);
            $table->unsignedInteger('party_size');
            $table->timestamp('reserved_at');
            $table->unsignedInteger('duration_minutes');
            $table->string('status', 20)->default('booked');
            $table->timestamps();

            $table->index(['outlet_id', 'table_id', 'reserved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_reservations');

        Schema::table('fnb_order_queues', function (Blueprint $table) {
            $table->dropColumn('pickup_at');
        });
    }
};

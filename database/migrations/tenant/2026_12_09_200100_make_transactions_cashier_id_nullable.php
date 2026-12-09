<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QR draft orders (origin = qr) are created before any cashier touches them, so there is no
 * cashier. QrOrderService writes cashier_id = null, which the original NOT NULL column rejected
 * (every QR checkout returned 500). Sales returns already use a nullable cashier_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('cashier_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Rows created by QR drafts have no cashier; restoring NOT NULL would fail for them.
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('cashier_id')->nullable(false)->change();
        });
    }
};

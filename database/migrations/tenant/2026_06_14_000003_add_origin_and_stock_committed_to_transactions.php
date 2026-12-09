<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'origin')) {
                $table->string('origin')->default('pos')->after('id');
            }

            if (! Schema::hasColumn('transactions', 'stock_committed')) {
                $table->boolean('stock_committed')->default(true)->after('origin');
            }

            if (! Schema::hasColumn('transactions', 'public_receipt_token')) {
                $table->string('public_receipt_token')->nullable()->after('payment_reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            if (Schema::hasColumn('transactions', 'public_receipt_token')) {
                $table->dropColumn('public_receipt_token');
            }

            if (Schema::hasColumn('transactions', 'stock_committed')) {
                $table->dropColumn('stock_committed');
            }

            if (Schema::hasColumn('transactions', 'origin')) {
                $table->dropColumn('origin');
            }
        });
    }
};

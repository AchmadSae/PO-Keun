<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            if (! Schema::hasColumn('transaction_details', 'kitchen_status')) {
                $table->string('kitchen_status')->default('queued')->after('pricing_group_label');
            }

            if (! Schema::hasColumn('transaction_details', 'kitchen_notes')) {
                $table->text('kitchen_notes')->nullable()->after('kitchen_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('transaction_details', function (Blueprint $table) {
            if (Schema::hasColumn('transaction_details', 'kitchen_notes')) {
                $table->dropColumn('kitchen_notes');
            }

            if (Schema::hasColumn('transaction_details', 'kitchen_status')) {
                $table->dropColumn('kitchen_status');
            }
        });
    }
};

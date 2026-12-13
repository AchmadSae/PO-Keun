<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0004: an F&B table stands in one outlet; a QR order is placed in the outlet of its table.
 * Existing tables move to the default outlet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tables', function (Blueprint $table) {
            $table->foreignId('outlet_id')->nullable()->constrained()->restrictOnDelete();
            $table->index('outlet_id');
        });

        DB::table('tables')->whereNull('outlet_id')
            ->update(['outlet_id' => DB::table('outlets')->where('is_default', true)->value('id')]);
    }

    public function down(): void
    {
        Schema::table('tables', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outlet_id');
        });
    }
};

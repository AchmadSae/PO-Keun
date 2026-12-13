<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0004: sales records belong to an outlet. Existing rows take the outlet of their
 * cashier shift (transactions), of their transaction (returns, profits, receivables),
 * or the default outlet.
 */
return new class extends Migration
{
    private const TABLES = ['transactions', 'carts', 'sales_returns', 'profits', 'receivables'];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('outlet_id')->nullable()->constrained()->restrictOnDelete();
                $table->index(['outlet_id', 'created_at']);
            });
        }

        $defaultId = DB::table('outlets')->where('is_default', true)->value('id');

        DB::statement('UPDATE transactions t SET outlet_id = s.outlet_id FROM cashier_shifts s WHERE t.cashier_shift_id = s.id AND t.outlet_id IS NULL');
        DB::table('transactions')->whereNull('outlet_id')->update(['outlet_id' => $defaultId]);

        foreach (['sales_returns', 'profits', 'receivables'] as $tableName) {
            DB::statement("UPDATE {$tableName} x SET outlet_id = t.outlet_id FROM transactions t WHERE x.transaction_id = t.id AND x.outlet_id IS NULL");
        }

        foreach (self::TABLES as $tableName) {
            DB::table($tableName)->whereNull('outlet_id')->update(['outlet_id' => $defaultId]);
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('outlet_id');
            });
        }
    }
};

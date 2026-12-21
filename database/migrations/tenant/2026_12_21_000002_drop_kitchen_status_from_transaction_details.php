<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * P4-05 (#38): the per-item kitchen_status/kitchen_notes columns on transaction_details
 * (added 2026-06-14, never wired to any feature) are replaced by fnb_order_queues.status,
 * the single source of truth for an order's kitchen state. Before dropping them, any
 * kitchen_status more advanced than "queued" is folded into its order's queue status, so no
 * real progress already recorded is lost.
 */
return new class extends Migration
{
    private const RANK = ['queued' => 0, 'preparing' => 1, 'ready' => 2, 'served' => 3];

    public function up(): void
    {
        if (Schema::hasColumn('transaction_details', 'kitchen_status')) {
            $this->foldKitchenStatusIntoQueues();

            Schema::table('transaction_details', function (Blueprint $table) {
                if (Schema::hasColumn('transaction_details', 'kitchen_notes')) {
                    $table->dropColumn('kitchen_notes');
                }

                $table->dropColumn('kitchen_status');
            });
        }
    }

    public function down(): void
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

    private function foldKitchenStatusIntoQueues(): void
    {
        DB::table('transaction_details')
            ->select('transaction_id', 'kitchen_status')
            ->whereNotNull('kitchen_status')
            ->get()
            ->groupBy('transaction_id')
            ->each(function ($rows, $transactionId) {
                $mostAdvanced = $rows->pluck('kitchen_status')
                    ->filter(fn ($status) => isset(self::RANK[$status]))
                    ->sortByDesc(fn ($status) => self::RANK[$status])
                    ->first();

                if ($mostAdvanced === null) {
                    return;
                }

                $queue = DB::table('fnb_order_queues')->where('transaction_id', $transactionId)->first();

                if (! $queue || $queue->status === 'cancelled') {
                    return;
                }

                if (self::RANK[$mostAdvanced] > (self::RANK[$queue->status] ?? 0)) {
                    DB::table('fnb_order_queues')->where('id', $queue->id)->update(['status' => $mostAdvanced]);
                }
            });
    }
};

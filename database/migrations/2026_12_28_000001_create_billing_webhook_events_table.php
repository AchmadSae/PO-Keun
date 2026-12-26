<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P6-02: every verified billing notification from the payment provider, one row per provider event.
 * The unique (provider, event_id) pair is the idempotency key: a repeated delivery finds the row and
 * only bumps received_count. Reconciliation reads this table (subscriptions:reconcile).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 16); // midtrans | xendit
            $table->string('event_id'); // provider transaction id + status: the same event is delivered with the same id
            $table->string('invoice_number', 64)->nullable()->index(); // what the provider echoes back (order_id / external_id)
            $table->foreignId('subscription_invoice_id')->nullable()->constrained('subscription_invoices')->nullOnDelete();
            $table->string('provider_status', 32);
            $table->string('normalized_status', 16); // paid | pending | failed
            $table->bigInteger('amount')->nullable(); // IDR as reported by the provider
            // applied | already_paid | ignored | invoice_not_found | amount_mismatch | invoice_not_payable | reference_conflict
            $table->string('outcome', 32)->index();
            $table->unsignedInteger('received_count')->default(1);
            $table->jsonb('payload'); // without signature fields
            $table->timestamp('received_at');
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_webhook_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central billing: subscription lifecycle and invoices (PRD §8.2, §13.1).
 * Tables only — billing/entitlement logic is Phase 6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 30)->index();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            // trialing | active | past_due | grace | suspended | cancelled | expired (SUB-002)
            $table->string('status', 32)->default('trialing')->index();
            $table->string('provider', 32)->nullable();
            $table->string('provider_ref')->nullable()->unique();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onUpdate('cascade')->restrictOnDelete();
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('tenant_id', 30)->index();
            $table->string('number', 64)->unique();
            $table->bigInteger('amount'); // IDR smallest unit
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 32)->default('open')->index(); // draft | open | paid | void | uncollectible
            $table->string('provider_ref')->nullable()->unique(); // idempotency for provider callbacks (SUB-004)
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->jsonb('plan_snapshot')->nullable(); // plan changes never alter historical invoices (SUB-001)
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->onUpdate('cascade')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
    }
};

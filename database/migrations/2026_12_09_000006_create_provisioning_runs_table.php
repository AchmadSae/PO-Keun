<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central: resumable, idempotent provisioning record (TEN-002, PRD §12.2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provisioning_runs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 30)->index(); // no FK: a run is recorded before the tenant row exists
            $table->string('run_key', 64)->unique();
            $table->string('last_step', 64)->nullable(); // last step that completed successfully
            $table->string('status', 32)->default('running')->index(); // running | failed | completed
            $table->string('error_code', 64)->nullable();
            $table->text('error_summary')->nullable(); // error-safe summary, never secrets
            $table->jsonb('options')->nullable(); // plan, admin email, domain, profile — never passwords
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provisioning_runs');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central: one row per client/business account (ADR-0002, PRD §13.1).
 * `id` is the immutable public slug; the tenant database is pos_t_<slug>.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id', 30)->primary(); // slug: ^[a-z][a-z0-9-]{2,29}$
            $table->string('name');
            $table->string('status', 32)->default('provisioning')->index();
            $table->string('tier', 64)->nullable();
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('locale', 16)->default('id');
            $table->timestamps();
            $table->jsonb('data')->nullable(); // stancl internal attributes (tenancy_db_name) + metadata
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};

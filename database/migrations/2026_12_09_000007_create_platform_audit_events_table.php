<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central: platform-level audit/security events. No tenant operational detail (ADR-0002). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 96)->index(); // tenant.provisioned, platform.login, ...
            $table->string('actor_type', 32)->nullable(); // platform_user | system | cli
            $table->string('actor_id', 64)->nullable();
            $table->string('tenant_id', 30)->nullable()->index();
            $table->jsonb('context')->nullable(); // redacted, no secrets/PII beyond what is needed
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_events');
    }
};

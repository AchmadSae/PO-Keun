<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Central: host → tenant mapping. Supports several domains per tenant from day one (PRD §10.1). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 255)->unique();
            $table->string('tenant_id', 30)->index();
            $table->string('type', 32)->default('subdomain'); // subdomain | custom
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            // Tenant deletion is a separate audited operation (PRD §13.4); never cascade silently.
            $table->foreign('tenant_id')->references('id')->on('tenants')->onUpdate('cascade')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
    }
};

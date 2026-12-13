<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's business profile assignment (ADR-0003, ADR-0002 approved decision 2: the
 * registry is central, the assignment and its validated config live in the tenant DB).
 * One row per tenant database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('default_business_profile', 64);
            // Profiles an outlet may override to (ADR-0004); always contains the default.
            $table->jsonb('enabled_business_profiles');
            $table->jsonb('config')->nullable();
            $table->string('profile_version', 16)->default('1');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_profiles');
    }
};

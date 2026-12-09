<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central registry: plans, business profiles, capabilities and their pivots (PRD §13.1, ADR-0002 decision 2).
 * Tables only — capability resolution logic belongs to ADR-0003.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->bigInteger('price')->default(0); // IDR smallest unit
            $table->string('interval', 16)->default('month'); // month | year
            $table->jsonb('features')->nullable();
            $table->jsonb('limits')->nullable();
            $table->jsonb('supported_verticals')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('business_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique(); // fnb | retail_store
            $table->string('name');
            $table->string('version', 16)->default('1');
            $table->jsonb('config_schema')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('capabilities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('vertical', 32)->default('core'); // core | fnb | retail
            $table->jsonb('config_schema')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('profile_capabilities', function (Blueprint $table) {
            $table->foreignId('business_profile_id')->constrained('business_profiles')->cascadeOnDelete();
            $table->foreignId('capability_id')->constrained('capabilities')->cascadeOnDelete();
            $table->boolean('default_enabled')->default(true);
            $table->primary(['business_profile_id', 'capability_id']);
        });

        Schema::create('plan_capabilities', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->foreignId('capability_id')->constrained('capabilities')->cascadeOnDelete();
            $table->jsonb('limit_override')->nullable();
            $table->primary(['plan_id', 'capability_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_capabilities');
        Schema::dropIfExists('profile_capabilities');
        Schema::dropIfExists('capabilities');
        Schema::dropIfExists('business_profiles');
        Schema::dropIfExists('plans');
    }
};

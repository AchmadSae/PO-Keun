<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-0004: outlets inside a tenant. Every existing tenant gets one default outlet
 * ("Outlet Utama"); existing users get access to it and existing shifts move to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            // Override of the tenant's default business profile; null = tenant default.
            $table->string('business_profile', 64)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // At most one default outlet per tenant.
        DB::statement('CREATE UNIQUE INDEX outlets_single_default ON outlets (is_default) WHERE is_default');

        Schema::create('outlet_profile_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->string('from_profile', 64)->nullable();
            $table->string('to_profile', 64)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
        });

        Schema::create('outlet_user', function (Blueprint $table) {
            $table->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['outlet_id', 'user_id']);
        });

        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->foreignId('outlet_id')->nullable()->after('user_id')->constrained()->restrictOnDelete();
            $table->index(['outlet_id', 'status']);
        });

        $now = now();
        $defaultId = DB::table('outlets')->insertGetId([
            'code' => 'UTAMA',
            'name' => 'Outlet Utama',
            'is_default' => true,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::statement(
            'INSERT INTO outlet_user (outlet_id, user_id, created_at, updated_at) SELECT ?, id, ?, ? FROM users',
            [$defaultId, $now, $now]
        );

        DB::table('cashier_shifts')->whereNull('outlet_id')->update(['outlet_id' => $defaultId]);
    }

    public function down(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('outlet_id');
        });
        Schema::dropIfExists('outlet_user');
        Schema::dropIfExists('outlet_profile_histories');
        Schema::dropIfExists('outlets');
    }
};

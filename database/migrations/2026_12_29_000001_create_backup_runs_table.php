<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P6-04, central: one row per backup attempt of the central database or of one tenant database.
 * No foreign key to tenants: the history must outlive a tenant. Dumps are on the backup disk, never here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 16); // central | tenant
            $table->string('tenant_id', 30)->nullable();
            $table->string('database', 128);
            $table->string('status', 16)->default('running'); // running | completed | failed
            $table->string('path')->nullable(); // dump file on the backup disk
            $table->string('files_path')->nullable(); // tenant upload archive on the backup disk
            $table->unsignedBigInteger('size_bytes')->nullable(); // dump + files
            $table->string('checksum', 64)->nullable(); // sha256 of the dump
            $table->text('error_summary')->nullable(); // error-safe summary, never secrets
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('verified_at')->nullable(); // last successful restore drill from this backup
            $table->string('verified_note')->nullable();
            $table->timestamp('pruned_at')->nullable(); // files deleted after retention; the row stays as history
            $table->timestamps();

            $table->index(['scope', 'tenant_id', 'status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_runs');
    }
};

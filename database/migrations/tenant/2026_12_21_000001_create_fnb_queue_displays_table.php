<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P4-04: the opaque token that identifies an outlet's public queue display screen, the
 * same pattern as a table's qr_uuid or a transaction's public_receipt_token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fnb_queue_displays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outlet_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_queue_displays');
    }
};

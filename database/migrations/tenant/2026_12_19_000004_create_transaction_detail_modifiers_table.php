<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P4-02 (ADR-0005): the modifiers chosen on an order line, copied when the line is created.
 * `modifier_group_id`/`modifier_id` are kept only for traceability; group_name/modifier_name/
 * price_delta are the snapshot a past order is read from, so editing or deleting the modifier
 * later never changes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_detail_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_detail_id')->constrained('transaction_details')->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->nullable()->constrained('modifier_groups')->nullOnDelete();
            $table->foreignId('modifier_id')->nullable()->constrained('modifiers')->nullOnDelete();
            $table->string('group_name');
            $table->string('modifier_name');
            $table->integer('price_delta');
            $table->unsignedInteger('qty');
            $table->timestamps();

            $table->index('transaction_detail_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_detail_modifiers');
    }
};

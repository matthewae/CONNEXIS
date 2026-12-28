<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('requisition_fulfilments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_item_id')->constrained()->restrictOnDelete();
            $table->morphs('source');
            $table->decimal('planned_quantity', 18, 4);
            $table->decimal('fulfilled_quantity', 18, 4)->default(0);
            $table->timestamps();

            $table->unique(['requisition_item_id', 'source_type', 'source_id'], 'requisition_fulfilments_line_source_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('requisition_fulfilments');
    }
};

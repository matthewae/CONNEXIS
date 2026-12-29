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
        Schema::create('equipment_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('rate', 18, 2);
            $table->string('rate_basis', 10);
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'effective_from']);
        });

        Schema::create('equipment_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('used_on');
            $table->string('state', 10);
            $table->decimal('hours', 5, 2)->nullable();
            $table->string('notes', 200)->nullable();
            $table->decimal('rate', 18, 2)->nullable();
            $table->string('rate_basis', 10)->nullable();
            $table->decimal('cost', 18, 2)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['equipment_unit_id', 'project_id', 'used_on']);
            $table->index(['project_id', 'used_on']);
        });

        Schema::create('equipment_rental_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_rental_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_rental_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('equipment_movement_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('quantity', 12, 2);
            $table->decimal('proposed_quantity', 12, 2);
            $table->decimal('amount', 18, 2);
            $table->decimal('cost', 18, 2);
            $table->string('notes', 300)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment_rental_charges');
        Schema::dropIfExists('equipment_usages');
        Schema::dropIfExists('equipment_rates');
    }
};

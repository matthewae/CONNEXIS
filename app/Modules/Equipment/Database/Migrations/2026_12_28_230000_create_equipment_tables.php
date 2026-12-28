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
        Schema::create('equipment_rentals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 80)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('delivery_address', 300)->nullable();
            $table->string('terms', 1000)->nullable();
            $table->decimal('mobilization_cost', 18, 2)->default(0);
            $table->decimal('subtotal', 18, 2);
            $table->string('tax_mode', 20);
            $table->decimal('tax_rate', 9, 4);
            $table->string('tax_portion', 10);
            $table->decimal('tax_base', 18, 2);
            $table->decimal('tax_total', 18, 2);
            $table->decimal('grand_total', 18, 2);
            $table->string('status', 20);
            $table->date('reminded_on')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['status', 'ends_on']);
        });

        Schema::create('equipment_rental_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_rental_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requisition_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('duration', 9, 2);
            $table->decimal('rate', 18, 2);
            $table->string('rate_basis', 10);
            $table->decimal('line_total', 18, 2);
            $table->date('charged_until')->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('equipment_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->string('ownership', 10);
            $table->foreignId('equipment_rental_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('serial_number', 100)->nullable();
            $table->string('description', 200)->nullable();
            $table->date('acquired_on')->nullable();
            $table->decimal('acquisition_cost', 18, 2)->nullable();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->string('condition', 20);
            $table->string('holder_name', 120)->nullable();
            $table->date('due_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['item_id', 'status']);
        });

        Schema::create('equipment_movements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 80)->unique();
            $table->string('type', 20);
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('from_project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->foreignId('to_project_id')->nullable()->constrained('projects')->restrictOnDelete();
            $table->date('moved_on');
            $table->string('handed_by', 120)->nullable();
            $table->string('received_by', 120)->nullable();
            $table->date('due_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'moved_on']);
        });

        Schema::create('equipment_movement_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_movement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
            $table->string('status_before', 20)->nullable();
            $table->string('condition_before', 20)->nullable();
            $table->string('holder_before', 120)->nullable();
            $table->date('due_before')->nullable();
            $table->string('condition_after', 20);
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->unique(['equipment_movement_id', 'equipment_unit_id'], 'equipment_movement_items_movement_unit_unique');
        });

        Schema::create('equipment_stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('opened_by')->constrained('equipment_movements')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('equipment_movements')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'starts_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('equipment_stays');
        Schema::dropIfExists('equipment_movement_items');
        Schema::dropIfExists('equipment_movements');
        Schema::dropIfExists('equipment_units');
        Schema::dropIfExists('equipment_rental_items');
        Schema::dropIfExists('equipment_rentals');
    }
};

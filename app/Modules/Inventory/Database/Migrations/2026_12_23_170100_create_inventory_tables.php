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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_documents', function (Blueprint $table) {
            $table->id();
            $table->string('number', 80)->unique();
            $table->string('type', 20);
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('destination_warehouse_id')->nullable()->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained('stock_documents')->restrictOnDelete();
            $table->date('occurred_on');
            $table->string('work_area', 200)->nullable();
            $table->string('received_by', 150)->nullable();
            $table->string('reason', 300)->nullable();
            $table->string('status', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'type', 'status']);
        });

        Schema::create('stock_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('unit_factor', 18, 4);
            $table->decimal('quantity', 18, 4);
            $table->decimal('base_quantity', 18, 4);
            $table->decimal('expected_quantity', 18, 4)->nullable();
            $table->decimal('unit_cost', 18, 4)->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->unique(['stock_document_id', 'item_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->decimal('quantity_in', 18, 4);
            $table->decimal('quantity_out', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('value', 18, 2);
            $table->date('occurred_on');
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('reference_number', 80);
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 200)->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');

            $table->index(['warehouse_id', 'item_id', 'occurred_on', 'id'], 'stock_movements_ledger_index');
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('value', 18, 2)->default(0);
            $table->decimal('minimum_quantity', 18, 4)->nullable();
            $table->timestamps();

            $table->unique(['warehouse_id', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_document_items');
        Schema::dropIfExists('stock_documents');
        Schema::dropIfExists('warehouses');
    }
};

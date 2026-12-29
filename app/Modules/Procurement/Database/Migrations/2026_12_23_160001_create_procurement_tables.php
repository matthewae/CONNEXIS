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
        Schema::create('requisitions', function (Blueprint $table) {
            $table->id();
            $table->string('number', 80)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('purpose', 200);
            $table->date('needed_on');
            $table->string('notes', 1000)->nullable();
            $table->string('status', 20);
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('requisition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('unit_factor', 18, 4);
            $table->decimal('quantity', 18, 4);
            $table->decimal('approved_quantity', 18, 4)->nullable();
            $table->string('status', 20);
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->unique(['requisition_id', 'item_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 80)->unique();
            $table->string('type', 20);
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->date('ordered_on');
            $table->date('delivery_on')->nullable();
            $table->string('delivery_address', 300)->nullable();
            $table->string('terms', 1000)->nullable();
            $table->decimal('subtotal', 18, 2);
            $table->decimal('discount_amount', 18, 2);
            $table->decimal('discount_total', 18, 2);
            $table->string('tax_mode', 20);
            $table->decimal('tax_rate', 9, 4);
            $table->string('tax_portion', 10);
            $table->decimal('tax_base', 18, 2);
            $table->decimal('tax_total', 18, 2);
            $table->decimal('grand_total', 18, 2);
            $table->string('status', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requisition_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('unit_factor', 18, 4);
            $table->decimal('quantity', 18, 4);
            $table->decimal('base_quantity', 18, 4);
            $table->decimal('received_quantity', 18, 4)->default(0);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('discount_rate', 5, 2);
            $table->decimal('line_total', 18, 2);
            $table->string('notes', 300)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('requisition_items');
        Schema::dropIfExists('requisitions');
    }
};

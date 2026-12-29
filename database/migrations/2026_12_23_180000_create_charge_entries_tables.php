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
        // Holds no reference to the cost behind it: reports for clients read this table and nothing else.
        Schema::create('charge_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('module', 30);
            $table->foreignId('item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('description', 200);
            $table->date('occurred_on');
            $table->decimal('quantity', 18, 4);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('total_price', 18, 2);
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['project_id', 'occurred_on']);
        });

        Schema::create('charge_calculations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cost_entry_id')->constrained()->restrictOnDelete();
            $table->foreignId('charge_entry_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('pricing_rule_id')->constrained()->restrictOnDelete();
            $table->string('applied_method', 20);
            $table->decimal('applied_value', 18, 4);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('charge_calculations');
        Schema::dropIfExists('charge_entries');
    }
};

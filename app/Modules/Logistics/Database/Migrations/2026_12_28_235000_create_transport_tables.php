<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kinds of transport common in construction, so that the first order can be made right away.
     */
    private const STARTER_TYPES = ['Angkut material', 'Buang tanah', 'Buang puing', 'Angkut alat', 'Angkut pekerja'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transport_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transport_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('transport_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('origin', 200);
            $table->string('destination', 200);
            $table->date('transported_on');
            $table->string('vehicle_number', 100)->nullable();
            $table->string('responsible_name', 100);
            $table->string('purchase_order_reference', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->decimal('estimated_total', 18, 2)->default(0);
            $table->string('status', 20);
            $table->date('completed_on')->nullable();
            $table->decimal('actual_total', 18, 2)->nullable();
            $table->string('completion_notes', 300)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'completed_on']);
        });

        Schema::create('transport_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_order_id')->constrained()->restrictOnDelete();
            $table->string('description', 100);
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('planned_quantity', 18, 4);
            $table->decimal('actual_quantity', 18, 4)->nullable();
            $table->decimal('rate', 18, 2)->nullable();
            $table->decimal('total', 18, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('transport_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transport_order_id')->constrained()->restrictOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 18, 2);
            $table->string('method', 20);
            $table->string('notes', 200)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['transport_order_id', 'paid_on']);
        });

        DB::table('transport_types')->insert(array_map(
            fn (string $name): array => ['name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            self::STARTER_TYPES,
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transport_payments');
        Schema::dropIfExists('transport_lines');
        Schema::dropIfExists('transport_orders');
        Schema::dropIfExists('transport_types');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Positions common on construction sites, so that the first worker can be added right away.
     */
    private const STARTER_POSITIONS = [
        'Mandor', 'Kepala tukang', 'Tukang batu', 'Tukang besi', 'Tukang kayu', 'Tukang cat',
        'Tukang listrik', 'Tukang pipa', 'Tukang las', 'Operator alat', 'Pembantu tukang', 'Penjaga keamanan',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('workers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('class', 20);
            $table->foreignId('position_id')->constrained()->restrictOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('worker_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->unique()->constrained()->restrictOnDelete();
            $table->text('identity_number')->nullable();
            $table->char('identity_hash', 64)->nullable()->unique();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('worker_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('daily_rate', 15, 2);
            $table->date('effective_from');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['worker_id', 'effective_from']);
        });

        Schema::create('project_workers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'worker_id']);
        });

        DB::table('positions')->insert(array_map(fn (string $name): array => [
            'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ], self::STARTER_POSITIONS));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_workers');
        Schema::dropIfExists('worker_rates');
        Schema::dropIfExists('worker_identities');
        Schema::dropIfExists('workers');
        Schema::dropIfExists('positions');
    }
};

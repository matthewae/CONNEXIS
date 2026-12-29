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
        Schema::create('attendance_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'work_date']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_sheet_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('worker_class', 20);
            $table->foreignId('position_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->decimal('day_fraction', 3, 2);
            $table->char('checked_in_at', 5)->nullable();
            $table->char('checked_out_at', 5)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamps();

            $table->unique(['worker_id', 'work_date', 'project_id']);
            $table->index(['project_id', 'work_date']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('reason', 300);
            $table->string('status', 20);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'work_date']);
        });

        Schema::create('attendance_correction_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_correction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->json('before')->nullable();
            $table->json('after')->nullable();

            $table->unique(['attendance_correction_id', 'worker_id'], 'correction_lines_correction_worker_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_correction_lines');
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('attendance_sheets');
    }
};

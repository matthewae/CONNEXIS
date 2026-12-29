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
        Schema::create('overtime_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 60)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('purpose', 200);
            $table->char('planned_end', 5);
            $table->string('method', 20);
            $table->unsignedSmallInteger('requested_count');
            $table->unsignedBigInteger('draw_seed')->nullable();
            $table->unsignedSmallInteger('lookback_days')->nullable();
            $table->string('status', 20);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'work_date']);
        });

        Schema::create('overtime_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('overtime_assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('worker_id')->constrained()->restrictOnDelete();
            $table->string('worker_class', 20);
            $table->char('starts_at', 5);
            $table->unsignedSmallInteger('recent_count');
            $table->unsignedInteger('draw_number')->nullable();
            $table->unsignedSmallInteger('draw_rank')->nullable();
            $table->string('status', 20);
            $table->string('note', 200)->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('overtime_candidates')->restrictOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->char('ended_at', 5)->nullable();
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->timestamps();

            $table->unique(['overtime_assignment_id', 'worker_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('overtime_candidates');
        Schema::dropIfExists('overtime_assignments');
    }
};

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
        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 60);
            $table->unsignedTinyInteger('position');
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['document_type', 'position']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 60);
            $table->morphs('approvable');
            $table->string('subject_label', 200);
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->json('steps');
            $table->unsignedTinyInteger('current_step')->default(1);
            $table->foreignId('current_role_id')->nullable()->constrained('roles')->restrictOnDelete();
            $table->string('status', 20);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'current_role_id']);
            $table->index(['submitted_by', 'status']);
        });

        Schema::create('approval_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('step');
            $table->string('decision', 20);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_actions');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_steps');
    }
};

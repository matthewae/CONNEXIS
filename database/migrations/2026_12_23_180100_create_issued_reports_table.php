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
        Schema::create('issued_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('number', 80)->unique();
            $table->string('report', 60);
            $table->foreignId('document_id')->unique()->constrained()->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('item_category_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('search', 100)->nullable();
            // A PDF is revised once. A next correction revises the revision.
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('issued_reports')->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');

            $table->index(['project_id', 'issued_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issued_reports');
    }
};

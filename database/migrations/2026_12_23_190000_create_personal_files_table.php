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
        Schema::create('personal_files', function (Blueprint $table) {
            $table->id();
            $table->morphs('owner');
            $table->string('kind', 30);
            $table->string('path');
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64);
            $table->string('note', 200)->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('backed_up_at')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('personal_files');
    }
};

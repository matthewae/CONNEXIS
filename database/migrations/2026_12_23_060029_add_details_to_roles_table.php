<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('label', 100)->after('name');
            $table->string('description')->nullable()->after('label');
            $table->boolean('is_company_only')->default(false)->after('description');
            $table->boolean('is_system')->default(false)->after('is_company_only');
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['label', 'description', 'is_company_only', 'is_system']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Units common on construction sites, so that the first item can be added right away.
     */
    private const STARTER_UNITS = [
        'kg' => 'Kilogram', 'ton' => 'Ton', 'm' => 'Meter', 'm²' => 'Meter persegi', 'm³' => 'Meter kubik',
        'liter' => 'Liter', 'sak' => 'Sak', 'batang' => 'Batang', 'lembar' => 'Lembar', 'buah' => 'Buah',
        'unit' => 'Unit', 'set' => 'Set', 'dus' => 'Dus', 'rol' => 'Rol', 'rit' => 'Rit',
        'jam' => 'Jam', 'hari' => 'Hari',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('symbol', 20)->unique();
            $table->string('name', 60);
            $table->timestamps();
        });

        Schema::create('item_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('kind', 30);
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('type', 30);
            $table->string('contact_name', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address')->nullable();
            $table->string('tax_number', 30)->nullable();
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->foreignId('item_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('tracking', 20);
            $table->string('specification', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('item_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('factor', 18, 4);
            $table->timestamps();

            $table->unique(['item_id', 'unit_id']);
        });

        Schema::create('item_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('price', 18, 2);
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['item_id', 'effective_from']);
        });

        DB::table('units')->insert(array_map(fn (string $symbol, string $name): array => [
            'symbol' => $symbol, 'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ], array_keys(self::STARTER_UNITS), self::STARTER_UNITS));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('item_prices');
        Schema::dropIfExists('item_unit_conversions');
        Schema::dropIfExists('items');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('item_categories');
        Schema::dropIfExists('units');
    }
};

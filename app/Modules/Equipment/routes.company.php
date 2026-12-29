<?php

use App\Modules\Equipment\Http\MovementPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware("can:anywhere,'equipment.view'")->prefix('alat')->name('equipment.')->group(function (): void {
    Route::livewire('tarif', 'equipment::rate-index')->middleware("can:anywhere,'internal-prices.view'")->name('rates.index');

    Route::prefix('serah-terima')->name('store.movements.')->group(function (): void {
        Route::livewire('baru/{type}', 'equipment::movement-form')->name('create');
        Route::livewire('{movement}', 'equipment::movement-show')->whereNumber('movement')->name('show');
        Route::get('{movement}/pdf', MovementPdfController::class)->whereNumber('movement')->name('pdf');
    });

    Route::name('units.')->group(function (): void {
        Route::livewire('/', 'equipment::unit-index')->name('index');
        Route::livewire('baru', 'equipment::unit-form')->middleware("can:anywhere,'equipment.manage'")->name('create');
        Route::livewire('{unit}', 'equipment::unit-show')->whereNumber('unit')->name('show');
    });
});

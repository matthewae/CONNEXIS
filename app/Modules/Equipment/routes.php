<?php

use App\Modules\Equipment\Http\MovementPdfController;
use App\Modules\Equipment\Http\RentalPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:equipment.view,project')->prefix('alat')->name('equipment.')->group(function (): void {
    Route::livewire('/', 'equipment::site-index')->name('site.index');
    Route::livewire('pemakaian/{date}', 'equipment::usage-day')->where('date', '\d{4}-\d{2}-\d{2}')->name('usage.day');

    Route::prefix('serah-terima')->name('movements.')->group(function (): void {
        Route::livewire('/', 'equipment::movement-index')->name('index');
        Route::livewire('baru/{type}', 'equipment::movement-form')->name('create');
        Route::livewire('{movement}', 'equipment::movement-show')->whereNumber('movement')->name('show');
        Route::get('{movement}/pdf', MovementPdfController::class)->whereNumber('movement')->name('pdf');
    });
});

Route::prefix('sewa-alat')->name('equipment.rentals.')->group(function (): void {
    Route::livewire('{rental}/kedatangan', 'equipment::rental-arrival')->whereNumber('rental')->middleware('can:equipment.manage,project')->name('receive');

    Route::middleware('can:equipment.rentals.view,project')->group(function (): void {
        Route::livewire('/', 'equipment::rental-index')->name('index');
        Route::livewire('baru', 'equipment::rental-form')->middleware('can:equipment.rentals.manage,project')->name('create');
        Route::livewire('{rental}', 'equipment::rental-show')->whereNumber('rental')->name('show');
        Route::livewire('{rental}/ubah', 'equipment::rental-form')->whereNumber('rental')->middleware('can:equipment.rentals.manage,project')->name('edit');
        Route::get('{rental}/pdf', RentalPdfController::class)->whereNumber('rental')->middleware('can:equipment.rentals.export,project')->name('pdf');
    });
});

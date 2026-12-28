<?php

use Illuminate\Support\Facades\Route;

Route::middleware('can:workforce.attendance.view,project')->name('workforce.')->group(function (): void {
    Route::livewire('pekerja', 'workforce::crew-index')->name('crew.index');

    Route::prefix('absensi')->group(function (): void {
        Route::livewire('/', 'workforce::attendance-week')->name('attendance.index');
        Route::livewire('koreksi/{correction}', 'workforce::correction-show')->whereNumber('correction')->name('corrections.show');
        Route::livewire('{date}', 'workforce::attendance-day')->where('date', '\d{4}-\d{2}-\d{2}')->name('attendance.day');
    });
});

Route::middleware('can:workforce.overtime.view,project')->prefix('lembur')->name('workforce.overtime.')->group(function (): void {
    Route::livewire('/', 'workforce::overtime-index')->name('index');
    Route::livewire('baru', 'workforce::overtime-form')->middleware('can:workforce.overtime.manage,project')->name('create');
    Route::livewire('{overtime}', 'workforce::overtime-show')->whereNumber('overtime')->name('show');
});

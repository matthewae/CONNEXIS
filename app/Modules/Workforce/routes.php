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

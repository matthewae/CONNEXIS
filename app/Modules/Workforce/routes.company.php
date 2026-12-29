<?php

use App\Modules\Workforce\Http\WorkerFileController;
use Illuminate\Support\Facades\Route;

Route::middleware("can:anywhere,'workforce.attendance.view'")->prefix('pekerja')->name('workforce.')->group(function (): void {
    Route::livewire('jabatan', 'workforce::position-index')->name('positions.index');
    Route::livewire('hari-libur', 'workforce::holiday-index')->name('holidays.index');

    Route::name('workers.')->group(function (): void {
        Route::livewire('/', 'workforce::worker-index')->name('index');
        Route::livewire('baru', 'workforce::worker-form')->name('create');
        Route::livewire('{worker}', 'workforce::worker-show')->whereNumber('worker')->name('show');
        Route::livewire('{worker}/ubah', 'workforce::worker-form')->whereNumber('worker')->name('edit');
        Route::get('{worker}/berkas/{file}', WorkerFileController::class)->whereNumber(['worker', 'file'])->name('file');
    });
});

<?php

use App\Modules\Logistics\Http\OrderPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:logistics.view,project')->prefix('angkutan')->name('logistics.orders.')->group(function (): void {
    Route::livewire('/', 'logistics::order-index')->name('index');
    Route::livewire('baru', 'logistics::order-form')->middleware('can:logistics.manage,project')->name('create');
    Route::livewire('{order}', 'logistics::order-show')->whereNumber('order')->name('show');
    Route::livewire('{order}/ubah', 'logistics::order-form')->whereNumber('order')->middleware('can:logistics.manage,project')->name('edit');
    Route::get('{order}/pdf', OrderPdfController::class)->whereNumber('order')->name('pdf');
});

<?php

use App\Modules\Procurement\Http\PurchaseOrderPdfController;
use Illuminate\Support\Facades\Route;

Route::name('procurement.')->group(function (): void {
    Route::prefix('permintaan')->name('requisitions.')->group(function (): void {
        Route::livewire('/', 'procurement::requisition-index')->middleware('can:procurement.requests.view,project')->name('index');
        Route::livewire('baru', 'procurement::requisition-form')->middleware('can:procurement.requests.manage,project')->name('create');
        Route::livewire('{requisition}', 'procurement::requisition-show')->middleware('can:procurement.requests.view,project')->whereNumber('requisition')->name('show');
        Route::livewire('{requisition}/ubah', 'procurement::requisition-form')->middleware('can:procurement.requests.manage,project')->whereNumber('requisition')->name('edit');
    });

    Route::prefix('pembelian')->name('orders.')->group(function (): void {
        Route::livewire('/', 'procurement::order-index')->middleware('can:procurement.orders.view,project')->name('index');
        Route::livewire('po/baru', 'procurement::order-form')->middleware('can:procurement.orders.manage,project')->name('create');
        Route::livewire('tunai/baru', 'procurement::direct-purchase-form')->middleware('can:procurement.orders.manage,project')->name('direct');
        Route::livewire('{order}', 'procurement::order-show')->middleware('can:procurement.orders.view,project')->whereNumber('order')->name('show');
        Route::livewire('{order}/ubah', 'procurement::order-form')->middleware('can:procurement.orders.manage,project')->whereNumber('order')->name('edit');
        Route::livewire('{order}/terima', 'procurement::receipt-form')->middleware('can:inventory.manage,project')->whereNumber('order')->name('receive');
        Route::get('{order}/pdf', PurchaseOrderPdfController::class)->middleware(['can:procurement.orders.export,project', 'can:internal-prices.view,project'])->whereNumber('order')->name('pdf');
    });

    Route::prefix('penerimaan')->name('receipts.')->group(function (): void {
        Route::livewire('{receipt}', 'procurement::receipt-show')->middleware('can:inventory.view,project')->whereNumber('receipt')->name('show');
        Route::livewire('{receipt}/ubah', 'procurement::receipt-form')->middleware('can:inventory.manage,project')->whereNumber('receipt')->name('edit');
    });
});

<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Stock of one project
|--------------------------------------------------------------------------
|
| Core adds the prefix "proyek/{project}", authentication, project access, and the module switch.
|
*/

Route::name('inventory.')->prefix('gudang')->group(function (): void {
    Route::livewire('/', 'inventory::stock-index')->middleware('can:inventory.view,project')->name('stock.index');
    Route::livewire('transaksi', 'inventory::document-index')->middleware('can:inventory.view,project')->name('documents.index');
    Route::livewire('transaksi/baru/{type}', 'inventory::document-form')->middleware('can:inventory.manage,project')->name('documents.create');
    Route::livewire('transaksi/{document}', 'inventory::document-show')->middleware('can:inventory.view,project')->whereNumber('document')->name('documents.show');
});

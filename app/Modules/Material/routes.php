<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Material of one project
|--------------------------------------------------------------------------
|
| Core adds the prefix "proyek/{project}", authentication, project access, and the module switch.
|
*/

Route::name('material.')->group(function (): void {
    Route::livewire('buku-material', 'material::ledger')->middleware('can:inventory.view,project')->name('ledger');
});

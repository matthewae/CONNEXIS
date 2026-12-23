<?php

use Illuminate\Support\Facades\Route;

Route::get('data-contoh', fn (): string => 'Data semua proyek')
    ->middleware("can:anywhere,'sample.view'")
    ->name('sample-data.index');

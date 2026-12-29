<?php

use Illuminate\Support\Facades\Route;

Route::livewire('jenis-angkutan', 'logistics::type-index')->middleware("can:anywhere,'logistics.view'")->name('logistics.types.index');

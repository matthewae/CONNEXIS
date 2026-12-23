<?php

use App\Core\Projects\Models\Project;
use Illuminate\Support\Facades\Route;

Route::get('contoh', fn (Project $project): string => 'Isi modul contoh '.$project->code)
    ->middleware('can:sample.view,project')
    ->name('sample.index');

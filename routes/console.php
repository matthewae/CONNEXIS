<?php

use App\Core\System\RunMaintenance;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduled Tasks
|--------------------------------------------------------------------------
|
| Use Schedule::call() only. Schedule::command() and Schedule::exec() start a
| new process with proc_open(), which the hosting blocks.
|
*/

Schedule::call(fn () => app(RunMaintenance::class)())
    ->name('maintenance')
    ->everyFifteenMinutes()
    ->withoutOverlapping(120);

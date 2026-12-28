<?php

use App\Modules\Workforce\Http\CashAdvancePdfController;
use App\Modules\Workforce\Http\OvertimeLetterPdfController;
use App\Modules\Workforce\Http\PayslipPdfController;
use App\Modules\Workforce\Http\WageReceiptPdfController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:workforce.attendance.view,project')->name('workforce.')->group(function (): void {
    Route::livewire('pekerja', 'workforce::crew-index')->name('crew.index');

    Route::prefix('absensi')->group(function (): void {
        Route::livewire('/', 'workforce::attendance-week')->name('attendance.index');
        Route::livewire('koreksi/{correction}', 'workforce::correction-show')->whereNumber('correction')->name('corrections.show');
        Route::livewire('{date}', 'workforce::attendance-day')->where('date', '\d{4}-\d{2}-\d{2}')->name('attendance.day');
    });
});

Route::middleware('can:workforce.overtime.view,project')->prefix('lembur')->name('workforce.overtime.')->group(function (): void {
    Route::livewire('/', 'workforce::overtime-index')->name('index');
    Route::livewire('baru', 'workforce::overtime-form')->middleware('can:workforce.overtime.manage,project')->name('create');
    Route::livewire('{overtime}', 'workforce::overtime-show')->whereNumber('overtime')->name('show');
    Route::get('{overtime}/pdf', OvertimeLetterPdfController::class)->whereNumber('overtime')->name('pdf');
});

Route::middleware('can:workforce.payroll.view,project')->name('workforce.')->group(function (): void {
    Route::prefix('kasbon')->name('cash-advances.')->group(function (): void {
        Route::livewire('/', 'workforce::cash-advance-index')->name('index');
        Route::livewire('baru', 'workforce::cash-advance-form')->middleware('can:workforce.payroll.manage,project')->name('create');
        Route::livewire('{advance}', 'workforce::cash-advance-show')->whereNumber('advance')->name('show');
        Route::livewire('{advance}/ubah', 'workforce::cash-advance-form')->whereNumber('advance')->middleware('can:workforce.payroll.manage,project')->name('edit');
        Route::get('{advance}/pdf', CashAdvancePdfController::class)->whereNumber('advance')->middleware('can:workforce.payroll.export,project')->name('pdf');
    });

    Route::prefix('upah')->name('payroll.')->group(function (): void {
        Route::livewire('/', 'workforce::payroll-index')->name('index');
        Route::livewire('{period}', 'workforce::payroll-show')->whereNumber('period')->name('show');
        Route::livewire('{period}/{worker}', 'workforce::payslip-show')->whereNumber(['period', 'worker'])->name('payslip');

        Route::middleware('can:workforce.payroll.export,project')->whereNumber(['period', 'worker'])->group(function (): void {
            Route::get('{period}/pdf', WageReceiptPdfController::class)->name('receipt');
            Route::get('{period}/slip/pdf', PayslipPdfController::class)->name('payslips.pdf');
            Route::get('{period}/{worker}/pdf', PayslipPdfController::class)->name('payslip.pdf');
        });
    });
});

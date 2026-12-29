<?php

use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\FolderCostPdfController;
use App\Http\Controllers\FolderCostSheetController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ReportPdfController;
use App\Http\Controllers\ReportSheetController;
use App\Http\Controllers\ServerReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages before signing in
|--------------------------------------------------------------------------
|
| These are the only public pages. Fortify registers the matching POST
| routes with the addresses set in config/fortify.php.
|
*/

Route::middleware('guest')->group(function (): void {
    Route::view('masuk', 'auth.login')->name('login');
    Route::view('lupa-kata-sandi', 'auth.forgot-password')->name('password.request');
    Route::view('atur-ulang-kata-sandi/{token}', 'auth.reset-password')->name('password.reset');
});

/*
|--------------------------------------------------------------------------
| Core pages
|--------------------------------------------------------------------------
|
| Module pages are not listed here. Each module has its own routes.php,
| loaded under proyek/{project} by CoreServiceProvider.
|
*/

Route::middleware('auth')->group(function (): void {
    Route::get('/', HomeController::class)->name('home');

    Route::view('ganti-kata-sandi', 'auth.change-password')->name('password.change');
    Route::view('akun', 'account.show')->name('account');

    Route::livewire('proyek', 'projects::project-index')->name('projects.index');
    Route::livewire('proyek/baru', 'projects::project-form')->middleware('can:projects.manage')->name('projects.create');

    Route::middleware('project')->prefix('proyek/{project}')->name('projects.')->group(function (): void {
        Route::livewire('/', 'projects::project-show')->name('show');
        Route::livewire('pengaturan', 'settings::settings-page')->middleware('can:projects.manage,project')->name('settings');
        Route::livewire('pengaturan/margin', 'pricing::margin-page')->middleware('can:client-prices.view,project')->name('margins');
        Route::livewire('riwayat', 'audit::audit-index')->middleware('can:audit.view,project')->name('audit');
        Route::livewire('ubah', 'projects::project-form')->middleware('can:projects.manage,project')->name('edit');

        Route::prefix('laporan')->name('reports.')->group(function (): void {
            Route::livewire('/', 'reports::report-index')->name('index');
            Route::get('{report}/{version}', ReportPdfController::class)->name('pdf');
            Route::get('{report}/internal/excel', ReportSheetController::class)->name('sheet');
        });

        Route::livewire('dokumen', 'documents::document-index')->middleware('can:documents.view,project')->name('documents.index');
        Route::livewire('dokumen/unggah', 'documents::document-form')->middleware('can:documents.manage,project')->name('documents.create');
        Route::livewire('dokumen/{document}', 'documents::document-show')->middleware('can:documents.view,project')->whereNumber('document')->name('documents.show');
        Route::livewire('dokumen/{document}/ubah', 'documents::document-form')->middleware('can:documents.manage,project')->whereNumber('document')->name('documents.edit');
        Route::get('dokumen/{document}/berkas/{version}', DocumentFileController::class)->middleware('can:documents.view,project')->whereNumber(['document', 'version'])->name('documents.file');
    });

    Route::prefix('folder/{folder}/rekap-biaya')->whereNumber('folder')->name('folders.costs.')->group(function (): void {
        Route::livewire('/', 'costs::folder-cost-page')->name('index');
        Route::get('pdf', FolderCostPdfController::class)->name('pdf');
        Route::get('excel', FolderCostSheetController::class)->name('sheet');
    });

    Route::livewire('persetujuan', 'approvals::approval-index')->name('approvals.index');
    Route::livewire('notifikasi', 'notifications::notification-index')->name('notifications.index');

    Route::livewire('pemberi-kerja', 'projects::client-index')->middleware('can:clients.view')->name('clients.index');

    Route::livewire('pengguna', 'access::user-index')->middleware('can:users.view')->name('users.index');
    Route::livewire('pengguna/baru', 'access::user-form')->middleware('can:users.manage')->name('users.create');
    Route::livewire('pengguna/{user}', 'access::user-form')->middleware('can:users.view')->whereNumber('user')->name('users.edit');

    Route::livewire('peran', 'access::role-index')->middleware('can:roles.view')->name('roles.index');
    Route::livewire('peran/baru', 'access::role-form')->middleware('can:roles.view')->name('roles.create');
    Route::livewire('peran/{role}', 'access::role-form')->middleware('can:roles.view')->whereNumber('role')->name('roles.edit');

    Route::livewire('katalog', 'catalog::item-index')->middleware('can:open-catalog')->name('catalog.index');
    Route::livewire('katalog/kategori-satuan', 'catalog::catalog-lists')->middleware('can:open-catalog')->name('catalog.lists');
    Route::livewire('katalog/barang/baru', 'catalog::item-form')->middleware('can:catalog.manage')->name('catalog.create');
    Route::livewire('katalog/barang/{item}', 'catalog::item-show')->middleware('can:open-catalog')->name('catalog.show');
    Route::livewire('katalog/barang/{item}/ubah', 'catalog::item-form')->middleware('can:catalog.manage')->name('catalog.edit');
    Route::livewire('vendor', 'catalog::vendor-index')->middleware('can:open-catalog')->name('vendors.index');

    Route::livewire('riwayat', 'audit::audit-index')->middleware('can:audit.view')->name('audit.index');
    Route::livewire('pengaturan/margin', 'pricing::margin-page')->middleware('can:client-prices.view')->name('margins.index');
    Route::livewire('pengaturan', 'settings::settings-page')->middleware('can:settings.manage')->name('settings.index');
    Route::livewire('pengaturan/persetujuan', 'approvals::approval-flows')->middleware('can:settings.manage')->name('approvals.flows');
    Route::livewire('pengaturan/modul', 'modules::company-modules')->middleware('can:modules.manage')->name('modules.index');

    Route::middleware('can:system.manage')->prefix('pengaturan/server')->name('system.')->group(function (): void {
        Route::livewire('/', 'system::server-page')->name('index');
        Route::get('laporan', ServerReportController::class)->name('report');
        Route::get('cadangan/{name}', BackupDownloadController::class)->name('backup');
    });
});

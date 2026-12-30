<?php

use App\Http\Controllers\Api\Master\CompanyController;
use App\Http\Controllers\Api\Master\MasterAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Master console API — /api/v1/master/*
|--------------------------------------------------------------------------
| Mounted in bootstrap/app.php. The team that builds and runs the system
| signs in here (table `masters`, `php artisan master:create`) to manage the
| companies and their admins, and nothing else: these routes have no company,
| so nothing here can read a company's data (App\Support\CompanyContext).
|--------------------------------------------------------------------------
*/

Route::post('login', [MasterAuthController::class, 'login'])->middleware('throttle:master-login')->name('login');

Route::middleware(['auth:master', 'master.session'])->group(function () {
    Route::post('logout', [MasterAuthController::class, 'logout'])->name('logout');
    Route::get('me', [MasterAuthController::class, 'me'])->name('me');
    Route::put('account/password', [MasterAuthController::class, 'updatePassword'])
        ->middleware('login.password')->name('account.password');

    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
    // PUT with a logo arrives as POST + _method=PUT (multipart).
    Route::put('companies/{company}', [CompanyController::class, 'update'])
        ->whereNumber('company')->name('companies.update');
    Route::put('companies/{company}/status', [CompanyController::class, 'status'])
        ->whereNumber('company')->middleware('login.password')->name('companies.status');
    Route::put('companies/{company}/admin', [CompanyController::class, 'admin'])
        ->whereNumber('company')->middleware('login.password')->name('companies.admin');
});

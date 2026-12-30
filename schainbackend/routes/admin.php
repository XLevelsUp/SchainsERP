<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\Admin\AdminAccountController;
use App\Http\Controllers\Api\Admin\AdminAuthController;
use App\Http\Controllers\Api\Admin\AdminReportController;
use App\Http\Controllers\Api\SystemSettingController;
use App\Http\Controllers\Api\Admin\OpeningBalanceController;
use App\Http\Controllers\Api\Admin\RoleCashActionsController;
use App\Http\Controllers\Api\Admin\RoleStatusController;
use App\Http\Controllers\Api\Admin\UserFormProfileController;
use App\Http\Controllers\Api\Admin\UserStatusController;
use App\Http\Controllers\Api\CashHeadEmployeeMappingController;
use App\Http\Controllers\Api\CustomerTouchController;
use App\Http\Controllers\Api\HeadEmployeeMappingController;
use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\PhoneBookController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\UserDetailController;

/*
|--------------------------------------------------------------------------
| Admin console API — /api/v1/admin/*
|--------------------------------------------------------------------------
| Mounted in bootstrap/app.php with the `api` middleware group, the
| /api/v1/admin prefix and `admin.` route names.
|
| Admins are their own accounts (table `admins`), not heads. Their job
| (agreed 2026-11-20): create users, assign them to heads, and create
| roles and switch them on or off. Heads keep everything else in the app
| (routes/api.php).
|
| Past login, every route needs an admin-console token (`auth:admin` +
| EnsureAdminSession) and successful changes are audited (LogAdminAction).
| Assigning heads, deleting a user and switching a role on or off also need
| the admin's special password on the request (RequireSpecialPassword).
|--------------------------------------------------------------------------
*/

Route::post('login', [AdminAuthController::class, 'login'])
    ->middleware('throttle:admin-login')
    ->name('login');

Route::middleware(['auth:admin', 'company', 'admin.session', 'admin.audit'])->group(function () {
    Route::post('logout', [AdminAuthController::class, 'logout'])->name('logout');
    Route::get('me', [AdminAuthController::class, 'me'])->name('me');

    // The Dashboard, the first menu item (2026-12-16): the special password
    // on every load, like the company pages.
    Route::get('dashboard', [\App\Http\Controllers\Api\Admin\AdminDashboardController::class, 'show'])
        ->middleware('special.password')
        ->name('dashboard');

    // The admin's own column setup for the listing tables (2026-12-08).
    Route::get('column-preferences', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'index'])
        ->name('column-preferences.index');
    Route::put('column-preferences/{tableKey}', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'update'])
        ->name('column-preferences.update');
    Route::delete('column-preferences/{tableKey}', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'destroy'])
        ->name('column-preferences.destroy');

    // The admin's own account. Each needs the current value of the secret
    // being changed; throttled against guessing it.
    Route::middleware('throttle:6,1')->group(function () {
        Route::put('account/password', [AdminAccountController::class, 'updatePassword'])
            ->name('account.password');
        Route::put('account/special-password', [AdminAccountController::class, 'updateSpecialPassword'])
            ->name('account.special-password');
    });

    // Users. The form's sections and permissions depend on the user's role
    // (App\Support\UserFormProfiles): served by user-form-profiles, enforced
    // on save by user.profile. Sending heads (create, or an edit that changes
    // them) and deleting a user need the special password.
    Route::get('user-form-profiles', UserFormProfileController::class)->name('user-form-profiles');
    Route::get('user-details', [UserDetailController::class, 'index'])->name('user-details.index');
    Route::get('user-details/{user_detail}', [UserDetailController::class, 'show'])->name('user-details.show');
    Route::post('user-details', [UserDetailController::class, 'store'])
        ->middleware(['user.profile', 'special.password:head_mappings,cash_head_mappings,head_user_mappings,opening_balances'])
        ->name('user-details.store');
    Route::match(['put', 'patch'], 'user-details/{user_detail}', [UserDetailController::class, 'update'])
        ->middleware(['user.profile', 'special.password:head_mappings,cash_head_mappings,head_user_mappings'])
        ->name('user-details.update');
    Route::match(['put', 'patch'], 'user-details/{user_detail}/status', [UserStatusController::class, 'update'])
        ->whereNumber('user_detail')
        ->name('user-details.status');
    // Opening balance updates (agreed 2026-11-24): always the special
    // password. A new user's go with its create request (opening_balances).
    Route::post('user-details/{user_detail}/opening-balance', [OpeningBalanceController::class, 'store'])
        ->whereNumber('user_detail')
        ->middleware('special.password')
        ->name('user-details.opening-balance');
    Route::delete('user-details/{user_detail}', [UserDetailController::class, 'destroy'])
        ->middleware('special.password')
        ->name('user-details.destroy');

    // Assigning users to heads (stock and cash): always the special password.
    // HeadEmployeeMappingController has no show() or destroy().
    Route::get('head-employee-mappings', [HeadEmployeeMappingController::class, 'index'])
        ->name('head-employee-mappings.index');
    Route::get('cash-head-employee-mappings', [CashHeadEmployeeMappingController::class, 'index'])
        ->name('cash-head-employee-mappings.index');
    Route::get('cash-head-employee-mappings/{cash_head_employee_mapping}', [CashHeadEmployeeMappingController::class, 'show'])
        ->name('cash-head-employee-mappings.show');
    Route::middleware('special.password')->group(function () {
        Route::post('head-employee-mappings', [HeadEmployeeMappingController::class, 'store'])
            ->name('head-employee-mappings.store');
        Route::match(['put', 'patch'], 'head-employee-mappings/{head_employee_mapping}', [HeadEmployeeMappingController::class, 'update'])
            ->name('head-employee-mappings.update');
        Route::post('cash-head-employee-mappings', [CashHeadEmployeeMappingController::class, 'store'])
            ->name('cash-head-employee-mappings.store');
        Route::match(['put', 'patch'], 'cash-head-employee-mappings/{cash_head_employee_mapping}', [CashHeadEmployeeMappingController::class, 'update'])
            ->name('cash-head-employee-mappings.update');
        Route::delete('cash-head-employee-mappings/{cash_head_employee_mapping}', [CashHeadEmployeeMappingController::class, 'destroy'])
            ->name('cash-head-employee-mappings.destroy');
    });

    // Roles (agreed 2026-11-20): admins create and view them — a name and an
    // active status. No edit or delete. The list also feeds the Users form's
    // role picker.
    //
    // The status can be switched (agreed 2026-11-23), with the special
    // password. Switching a role off also locks its users out of the app
    // (RoleStatusController).
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::get('roles/{role}', [RoleController::class, 'show'])->name('roles.show');
    Route::match(['put', 'patch'], 'roles/{role}/status', [RoleStatusController::class, 'update'])
        ->whereNumber('role')
        ->middleware('special.password')
        ->name('roles.status');
    // Which Cash Management buttons the role's users get (2026-12-19), no
    // special password (agreed).
    Route::match(['put', 'patch'], 'roles/{role}/cash-actions', [RoleCashActionsController::class, 'update'])
        ->whereNumber('role')
        ->name('roles.cash-actions');

    // The phone book (agreed 2026-11-24): its own list of contacts, not the
    // users table. Users the console creates are added to it
    // (App\Support\PhoneBookSync); the app reads it on GET /phone-book.
    Route::get('phone-book', [PhoneBookController::class, 'index'])->name('phone-book.index');
    Route::post('phone-book', [PhoneBookController::class, 'store'])->name('phone-book.store');
    Route::match(['put', 'patch'], 'phone-book/{phone_book}', [PhoneBookController::class, 'update'])
        ->whereNumber('phone_book')
        ->name('phone-book.update');
    Route::delete('phone-book/{phone_book}', [PhoneBookController::class, 'destroy'])
        ->whereNumber('phone_book')
        ->middleware('special.password')
        ->name('phone-book.destroy');

    // Stock reports for every head (agreed 2026-11-24), read-only. Items OB &
    // CB and Consolidated are per head (head_id required); One Day Action
    // covers all heads unless head_id is given; ID Wise takes any stock ID.
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('items-obcb/export', [AdminReportController::class, 'exportItemsObcb'])->name('items-obcb.export');
        Route::get('items-obcb', [AdminReportController::class, 'itemsObcb'])->name('items-obcb');
        Route::get('consolidated/export', [AdminReportController::class, 'exportConsolidated'])->name('consolidated.export');
        Route::get('consolidated', [AdminReportController::class, 'consolidated'])->name('consolidated');
        Route::get('one-day-action', [AdminReportController::class, 'oneDayAction'])->name('one-day-action');
        Route::get('id-wise', [AdminReportController::class, 'idWise'])->name('id-wise');
        // Item Change / Item Conversion history (2026-11-25): every user's,
        // or one head's (with its mapped employees) when head_id is given.
        Route::get('item-changes', [AdminReportController::class, 'itemChanges'])->name('item-changes');
        Route::get('item-conversion-groups', [AdminReportController::class, 'itemConversionGroups'])->name('item-conversion-groups');
        // Roles History (2026-12-01): every user's balance, optionally one role.
        // Like every company group page, each load needs the special password (2026-12-02).
        Route::get('roles-history', [AdminReportController::class, 'rolesHistory'])
            ->middleware('special.password')
            ->name('roles-history');
        // The company group's Customers page (2026-12-02): same rules.
        Route::get('customers', [AdminReportController::class, 'customers'])
            ->middleware('special.password')
            ->name('customers');
        Route::get('employees', [AdminReportController::class, 'employees'])
            ->middleware('special.password')
            ->name('employees');
        // The Wastage Report and Gold Wastage Report (2026-12-03): no special password.
        Route::get('wastage', [AdminReportController::class, 'wastage'])->name('wastage');
        Route::get('gold-wastage', [AdminReportController::class, 'goldWastage'])->name('gold-wastage');
        Route::get('retailers', [AdminReportController::class, 'retailers'])
            ->middleware('special.password')
            ->name('retailers');
        // The Completed History Report (2026-12-02): same rules.
        Route::get('complete-history', [AdminReportController::class, 'completeHistory'])
            ->middleware('special.password')
            ->name('complete-history');
        // Customer FITEM (2026-12-10): same rules.
        Route::get('customer-fitem', [AdminReportController::class, 'customerFitem'])
            ->middleware('special.password')
            ->name('customer-fitem');
        // Closing Stock (2026-12-02): same rules, also for its two settings.
        Route::middleware('special.password')->group(function () {
            Route::get('closing-stock', [AdminReportController::class, 'closingStock'])->name('closing-stock');
            Route::put('closing-stock/per-gram-price', [AdminReportController::class, 'closingStockPerGramPrice'])
                ->name('closing-stock.per-gram-price');
            Route::put('closing-stock/item-settings', [AdminReportController::class, 'closingStockItemSettings'])
                ->name('closing-stock.item-settings');
        });
    });

    // Salary (agreed 2026-12-10): Salary Components, Salary Details and
    // Salary Given Details. Every list load needs the special password (each
    // list comes whole, so paging and filters don't ask again), and so does
    // every delete. Saves answer with the saved row.
    Route::prefix('salary')->name('salary.')->group(function () {
        Route::get('components', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'components'])
            ->middleware('special.password')->name('components.index');
        Route::post('components', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'storeComponent'])
            ->name('components.store');
        Route::match(['put', 'patch'], 'components/{component}', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'updateComponent'])
            ->whereNumber('component')->name('components.update');
        Route::delete('components/{component}', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'destroyComponent'])
            ->whereNumber('component')->middleware('special.password')->name('components.destroy');

        Route::get('details', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'details'])
            ->middleware('special.password')->name('details.index');
        Route::post('details', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'storeDetail'])
            ->name('details.store');
        Route::delete('details/{detail}', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'destroyDetail'])
            ->whereNumber('detail')->middleware('special.password')->name('details.destroy');

        Route::get('given', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'given'])
            ->middleware('special.password')->name('given.index');
        Route::post('given', [\App\Http\Controllers\Api\Admin\SalaryController::class, 'storeGiven'])
            ->name('given.store');
    });

    // The company group's pages that load nothing yet ask for the special
    // password on opening (2026-12-02).
    Route::post('company/verify-password', [\App\Http\Controllers\Api\CompanyAccessController::class, 'verify'])
        ->middleware('special.password')
        ->name('company.verify-password');

    // System settings, read-only here (e.g. company_name for the menu); heads
    // change them in the app's System Settings.
    Route::get('settings/{key}', [SystemSettingController::class, 'show'])->name('settings.show');

    // Read-only lookups for the Users form's item and customer touch pickers;
    // heads manage both lists in the app.
    Route::get('items', [ItemController::class, 'index'])->name('items.index');
    // The Items page lives in the console only (2026-11-24): create, edit and
    // delete items, including the order number every item dropdown follows.
    // The app reads items (GET /items) but no longer changes them.
    Route::post('items', [ItemController::class, 'store'])->name('items.store');
    Route::get('items/{item}', [ItemController::class, 'show'])->whereNumber('item')->name('items.show');
    Route::match(['put', 'patch'], 'items/{item}', [ItemController::class, 'update'])->whereNumber('item')->name('items.update');
    // Deleting needs the special password (2026-12-08), like every console delete.
    Route::delete('items/{item}', [ItemController::class, 'destroy'])->whereNumber('item')
        ->middleware('special.password')->name('items.destroy');
    Route::get('customer-touch', [CustomerTouchController::class, 'index'])->name('customer-touch.index');
    // Customer Touch is also managed from the console (2026-11-24); heads keep
    // theirs in the app.
    Route::post('customer-touch', [CustomerTouchController::class, 'store'])->name('customer-touch.store');
    Route::match(['put', 'patch'], 'customer-touch/{customer_touch}', [CustomerTouchController::class, 'update'])
        ->whereNumber('customer_touch')
        ->name('customer-touch.update');
    Route::delete('customer-touch/{customer_touch}', [CustomerTouchController::class, 'destroy'])
        ->whereNumber('customer_touch')
        ->middleware('special.password')
        ->name('customer-touch.destroy');
});

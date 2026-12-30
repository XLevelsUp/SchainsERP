<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\FitemBoxController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\UserDetailController;
use App\Http\Controllers\Api\CustomerTouchController;
use App\Http\Controllers\Api\CustomerTouchUserMappingController;
use App\Http\Controllers\Api\UsersItemsMappingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\HeadEmployeeMappingController;
use App\Http\Controllers\Api\CashHeadEmployeeMappingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CashTxnDetailController;
use App\Http\Controllers\Api\BankDetailController;
use App\Http\Controllers\Api\SaleGoldController;
use App\Http\Controllers\Api\PurchaseGoldController;
use App\Http\Controllers\Api\StockDetailsController;
use App\Http\Controllers\Api\ItemHistoryReportController;
use App\Http\Controllers\Api\CashToGoldController;
use App\Http\Controllers\Api\GoldToCashController;
use App\Http\Controllers\Api\CashCategoryController;
use App\Http\Controllers\Api\PhoneBookController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\SystemLogController;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/login', [AuthController::class, 'login']);

    // Protected routes. App tokens only: admin-console tokens belong to the
    // `admins` provider and Passport refuses them on this guard
    // (App\Support\AdminAccess). A user whose role was switched off in the
    // admin console is signed out on their next request (EnsureAppSession).
    Route::middleware(['auth:api', 'company', 'app.session'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        // The Dashboard, the first menu item (2026-12-16): own figures, every user.
        Route::get('/dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'show']);
        // The user's own column setup for the listing tables (2026-12-08).
        Route::get('/column-preferences', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'index']);
        Route::put('/column-preferences/{tableKey}', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'update']);
        Route::delete('/column-preferences/{tableKey}', [\App\Http\Controllers\Api\ColumnPreferenceController::class, 'destroy']);
        // The company group's pages that load nothing yet ask for an admin's
        // special password on opening (2026-12-02).
        Route::post('/company/verify-password', [\App\Http\Controllers\Api\CompanyAccessController::class, 'verify'])
            ->middleware('company.password');

        // Administration (BACKEND_TODO §26, agreed 2026-11-12): anyone signed
        // in may read these (the screens' pickers need them); only a HEAD may
        // change them, below.
        //
        // Users, their heads and roles are the exception (agreed 2026-11-20):
        // the admin console creates, edits and deletes users, assigns heads
        // and creates roles (routes/admin.php). The app keeps one creation,
        // Add Retailer on the Stock screen, limited to that customer by
        // EnsureQuickAddCustomer.
        $adminResources = [
            'user-details' => UserDetailController::class,
            'items' => ItemController::class,
            'fitem-boxes' => FitemBoxController::class,
            'roles' => RoleController::class,
            'customer-touch' => CustomerTouchController::class,
            'users-items-mappings' => UsersItemsMappingController::class,
            'head-employee-mappings' => HeadEmployeeMappingController::class,
            'cash-head-employee-mappings' => CashHeadEmployeeMappingController::class,
        ];
        foreach ($adminResources as $name => $controller) {
            // HeadEmployeeMappingController has no show().
            $only = $name === 'head-employee-mappings' ? ['index'] : ['index', 'show'];
            Route::apiResource($name, $controller)->only($only);
        }
        Route::post('user-details', [UserDetailController::class, 'store'])
            ->middleware(['act.as.head', 'quick.add.customer'])
            ->name('user-details.store');
        // Add User on the Stocks page (2026-12-24): role, name, phone and
        // Head lists only; the admin fills in the rest.
        Route::post('user-details/quick-add', [\App\Http\Controllers\Api\QuickAddUserController::class, 'store'])
            ->middleware('act.as.head')
            ->name('user-details.quick-add');
        // Every delete in the app asks for the user's login password again
        // (login.password, 2026-12-08). Column resets aren't deletes of data.
        Route::middleware('head.only')->group(function () use ($adminResources) {
            // Changed only in the admin console (routes/admin.php).
            // Items too (2026-11-24): the Items page is in the console only.
            $adminOwned = ['user-details', 'roles', 'items', 'head-employee-mappings', 'cash-head-employee-mappings'];
            foreach ($adminResources as $name => $controller) {
                if (!in_array($name, $adminOwned, true)) {
                    Route::apiResource($name, $controller)->except(['index', 'show'])
                        ->middlewareFor('destroy', 'login.password');
                }
            }

            Route::post('customer-touch-user-mappings', [CustomerTouchUserMappingController::class, 'store']);
            Route::put('customer-touch-user-mappings/{id}', [CustomerTouchUserMappingController::class, 'update']);
            Route::patch('customer-touch-user-mappings/{id}', [CustomerTouchUserMappingController::class, 'update']);
            Route::delete('customer-touch-user-mappings/{id}', [CustomerTouchUserMappingController::class, 'destroy'])
                ->middleware('login.password');
        });

        // Creating an order needs the "Create order shown" permission
        // (EnsureUserPermission, 2026-11-21); listing and editing don't.
        Route::apiResource('orders', \App\Http\Controllers\Api\OrderController::class)->except(['store'])
            ->middlewareFor('destroy', 'login.password');
        Route::post('orders', [\App\Http\Controllers\Api\OrderController::class, 'store'])
            ->middleware('user.permission:is_create_order_shown')
            ->name('orders.store');
        Route::post('fitems', [\App\Http\Controllers\Api\FitemController::class, 'store'])->middleware('act.as.head');

        Route::get('customer-touch-user-mappings', [CustomerTouchUserMappingController::class, 'index']);

        // The Stocks page's NEW OUT dropdowns (2026-12-24): Waste and Description.
        Route::get('wastage-types', [\App\Http\Controllers\Api\StockLookupController::class, 'wastageTypes']);
        Route::get('item-descriptions', [\App\Http\Controllers\Api\StockLookupController::class, 'itemDescriptions']);

        // Customer comments are saved from the Stock screen while entering
        // values, so operators with "Can act as head" may save them too.
        Route::put('user-details/{id}/update-cc', [UserDetailController::class, 'updateCc'])->middleware('act.as.head');
        Route::patch('user-details/{id}/update-cc', [UserDetailController::class, 'updateCc'])->middleware('act.as.head');

        // Cash Dashboard APIs (Must be above apiResource to prevent {id} interception)
        Route::get('report/cash-transactions-obcb', [ReportController::class, 'getCashTransactionsObcb']);
        Route::get('report/live-metal-balance', [ReportController::class, 'getLiveMetalBalance']);
        Route::get('report/one-day-action', [ReportController::class, 'getOneDayActionReport']);
        Route::get('report/daywise-grand', [ReportController::class, 'getDaywiseGrandReport']);
        Route::get('cash-txn-details/out-history', [CashTxnDetailController::class, 'getOutHistory']);
        Route::get('cash-txn-details/in-history', [CashTxnDetailController::class, 'getInHistory']);
        // Cash Management's green box for a salary person (2026-12-17).
        Route::get('cash-txn-details/salary-summary', [CashTxnDetailController::class, 'getSalarySummary']);
        Route::get('cash-txn-details/print-report', [CashTxnDetailController::class, 'getPrintReport']);
        Route::get('stock-details/history',        [StockDetailsController::class, 'getHistory']);
        Route::get('stock-details/cash-transaction-history', [StockDetailsController::class, 'getCashTransactionHistory']);
        Route::get('stock-details/available-metals', [StockDetailsController::class, 'getAvailableMetals']);
        Route::get('stock-details/head-stocks', [StockDetailsController::class, 'getHeadStocks']);
        Route::get('stock-details/available-lots', [StockDetailsController::class, 'getAvailableStockLots']);

        // The old store/update/destroy used column names the table no longer
        // has (DELETE removed an entry without restoring either balance), so
        // they stay unregistered. Deleting isn't allowed (agreed 2026-11-12).
        // New entries go through cash-txn-details/in, /out and /auto-entry;
        // edits through editEntry, heads only (BACKEND_TODO §17).
        Route::apiResource('cash-txn-details', CashTxnDetailController::class)->only(['index', 'show']);
        Route::put('cash-txn-details/{id}', [CashTxnDetailController::class, 'editEntry'])->middleware('head.only');
        Route::patch('cash-txn-details/{id}', [CashTxnDetailController::class, 'editEntry'])->middleware('head.only');

        // Gold entries are corrected, not edited in place: a reversal plus the
        // corrected entry (BACKEND_TODO §17 phase 3). Heads only.
        Route::middleware('head.only')->group(function () {
            Route::get('gold-entries/{id}', [\App\Http\Controllers\Api\GoldEntryController::class, 'show'])->whereNumber('id');
            Route::post('gold-entries/{id}/correct', [\App\Http\Controllers\Api\GoldEntryController::class, 'correct'])->whereNumber('id');
            // Numeric wastage lines the same way; {id} is the stock row id (§17).
            Route::get('numeric-wastage-entries/{direction}/{id}', [\App\Http\Controllers\Api\NumericWastageEntryController::class, 'show'])
                ->whereIn('direction', ['in', 'out'])->whereNumber('id');
            Route::post('numeric-wastage-entries/{direction}/{id}/correct', [\App\Http\Controllers\Api\NumericWastageEntryController::class, 'correct'])
                ->whereIn('direction', ['in', 'out'])->whereNumber('id');
        });
        // Cash categories and banks: read by everyone, changed by heads only (§26).
        Route::apiResource('cash-categories', CashCategoryController::class)->only(['index', 'show']);
        Route::apiResource('bank-details', BankDetailController::class)->only(['index', 'show']);
        Route::middleware('head.only')->group(function () {
            Route::apiResource('cash-categories', CashCategoryController::class)->except(['index', 'show'])
                ->middlewareFor('destroy', 'login.password');
            Route::apiResource('bank-details', BankDetailController::class)->except(['index', 'show'])
                ->middlewareFor('destroy', 'login.password');
        });
        Route::apiResource('phone-book', PhoneBookController::class)->only(['index', 'show'])
            ->middleware('user.permission:is_phone_book_need_shown');
        Route::post('cash-txn-details/{id}/images', [CashTxnDetailController::class, 'addImages'])->middleware('act.as.head');
        Route::delete('cash-txn-images/{imageId}', [CashTxnDetailController::class, 'deleteImage'])
            ->middleware(['act.as.head', 'login.password']);
        Route::apiResource('reminders', ReminderController::class)
            ->middlewareFor('destroy', 'login.password');

        // Entering cash and gold values: heads, or users with the "can act as
        // head" permission (EnsureCanActAsHead).
        //
        // cash.action (2026-12-19): each also refuses an action the other
        // party's role doesn't allow (App\Support\CashActions).
        Route::middleware('act.as.head')->group(function () {
            Route::post('purchase-gold', [PurchaseGoldController::class, 'store'])
                ->middleware('cash.action:PURCHASE_GOLD,customer_id');
            Route::post('sale-gold', [SaleGoldController::class, 'store'])
                ->middleware('cash.action:SALE_GOLD,customer_id');
            Route::post('cash-txn-details/in', [CashTxnDetailController::class, 'postIncome'])
                ->middleware('cash.action:RECEIVE,sender_id|given_by');
            Route::post('cash-txn-details/out', [CashTxnDetailController::class, 'postExpense'])
                ->middleware('cash.action:PAY,recipient_id|given_to');
            Route::post('cash-txn-details/auto-entry', [CashTxnDetailController::class, 'autoEntry'])
                ->middleware('cash.action:AUTO_ENTRY,cash_user_id');
            // Cash Management's Hide: one In and one Out entry of the same amount (2026-12-26).
            Route::post('cash-txn-details/hide-pair', [CashTxnDetailController::class, 'hidePair']);
            Route::post('cash-to-gold', [CashToGoldController::class, 'store'])
                ->middleware('cash.action:CASH_TO_GOLD,customer_id');
            Route::post('gold-to-cash', [GoldToCashController::class, 'store'])
                ->middleware('cash.action:GOLD_TO_CASH,customer_id');
        });
        
        // System Settings: read by everyone (the stock screens read
        // metal_popup_items), changed by heads only (§26).
        Route::apiResource('settings', \App\Http\Controllers\Api\SystemSettingController::class)
            ->only(['index', 'show'])
            ->parameters(['settings' => 'key']);
        Route::apiResource('settings', \App\Http\Controllers\Api\SystemSettingController::class)
            ->except(['index', 'show'])
            ->parameters(['settings' => 'key'])
            ->middleware('head.only')
            ->middlewareFor('destroy', 'login.password');

        // System Audit Logs: heads only (checked in the controller). Admin
        // console actions appear here too (module ADMIN).
        Route::get('system-logs/filters', [SystemLogController::class, 'filters']);
        Route::get('system-logs', [SystemLogController::class, 'index']);
        Route::get('system-logs/{id}', [SystemLogController::class, 'show']);
    });
});

Route::prefix('v1/stock')->middleware(['auth:api', 'company', 'app.session'])->group(function () {
    // Entering stock values: heads, or users with the "can act as head"
    // permission (EnsureCanActAsHead).
    Route::middleware('act.as.head')->group(function () {
        Route::post('out', [StockDetailsController::class, 'postStockOut']);
        Route::post('in', [StockDetailsController::class, 'postStockIn']);
        // Each also needs its own permission (EnsureUserPermission, 2026-11-21).
        Route::post('item-change', [StockDetailsController::class, 'postItemChange'])
            ->middleware('user.permission:is_item_change_need_shown');
        Route::post('item-conversion', [StockDetailsController::class, 'postItemConversion'])
            ->middleware('user.permission:is_item_conversion_need_shown');
        Route::post('gms-out', [StockDetailsController::class, 'postGmsOut']);
        Route::post('gms-in', [StockDetailsController::class, 'postGmsIn']);
        Route::post('numeric-waste', [StockDetailsController::class, 'postNumericWaste']);
        Route::post('numeric-waste-in', [StockDetailsController::class, 'postNumericWasteIn']);
        Route::post('auto-entry', [StockDetailsController::class, 'postAutoEntry']);
        Route::post('hide', [StockDetailsController::class, 'postHide']);
        Route::post('unhide', [StockDetailsController::class, 'postUnhide']);
        // A Pay to given_to: refused when given_to's role doesn't allow PAY (2026-12-19).
        Route::post('cash-out', [StockDetailsController::class, 'postCash'])
            ->middleware(['user.permission:is_cash_mngmt_need_to_shown', 'cash.action:PAY,given_to']);
    });

    Route::get('reports/items-obcb/export', [StockDetailsController::class, 'exportHistoryItemsObcb']);
    Route::get('reports/items-obcb', [StockDetailsController::class, 'getHistoryItemsObcb']);
    Route::get('reports/consolidated/export', [StockDetailsController::class, 'exportConsolidatedReport']);
    Route::get('reports/consolidated', [StockDetailsController::class, 'getConsolidatedReport']);
    Route::get('reports/id-wise', [StockDetailsController::class, 'getIdWiseReport']);

    // The history of Item Change / Item Conversion (2026-11-25): the user's
    // own records, plus a head's mapped employees'. Each needs the
    // permission of its Stocks page feature.
    Route::get('reports/item-changes', [ItemHistoryReportController::class, 'itemChanges'])
        ->middleware('user.permission:is_item_change_need_shown');
    Route::get('reports/item-conversion-groups', [ItemHistoryReportController::class, 'conversionGroups'])
        ->middleware('user.permission:is_item_conversion_need_shown');

    // Roles History (2026-12-01): everyone's balances, so heads only. Like
    // every company group page, each load needs the special password (2026-12-02).
    Route::get('reports/roles-history', [\App\Http\Controllers\Api\RolesHistoryReportController::class, 'index'])
        ->middleware(['head.only', 'company.password']);
    // The company group's Customers and Employees pages (2026-12-02): same rules.
    Route::get('reports/customers', [\App\Http\Controllers\Api\RolesHistoryReportController::class, 'customers'])
        ->middleware(['head.only', 'company.password']);
    Route::get('reports/employees', [\App\Http\Controllers\Api\RolesHistoryReportController::class, 'employees'])
        ->middleware(['head.only', 'company.password']);
    Route::get('reports/retailers', [\App\Http\Controllers\Api\RolesHistoryReportController::class, 'retailers'])
        ->middleware(['head.only', 'company.password']);
    // The Wastage Report and Gold Wastage Report (2026-12-03): every entry
    // with wastage, so heads only; not company pages (no special password).
    Route::get('reports/wastage', [\App\Http\Controllers\Api\WastageReportController::class, 'wastage'])
        ->middleware('head.only');
    Route::get('reports/gold-wastage', [\App\Http\Controllers\Api\WastageReportController::class, 'goldWastage'])
        ->middleware('head.only');
    // The Completed History Report (2026-12-02), a company group page: same rules.
    Route::get('reports/complete-history', [\App\Http\Controllers\Api\CompleteHistoryReportController::class, 'index'])
        ->middleware(['head.only', 'company.password']);
    // Customer FITEM (2026-12-10), a company group page: same rules.
    Route::get('reports/customer-fitem', [\App\Http\Controllers\Api\CustomerFitemReportController::class, 'index'])
        ->middleware(['head.only', 'company.password']);
    // Closing Stock (2026-12-02), a company group page: same rules, also for
    // its two settings (each answers with the refreshed report).
    Route::middleware(['head.only', 'company.password'])->group(function () {
        Route::get('reports/closing-stock', [\App\Http\Controllers\Api\ClosingStockController::class, 'index']);
        Route::put('reports/closing-stock/per-gram-price', [\App\Http\Controllers\Api\ClosingStockController::class, 'updatePerGramPrice']);
        Route::put('reports/closing-stock/item-settings', [\App\Http\Controllers\Api\ClosingStockController::class, 'updateItemSettings']);
    });
});
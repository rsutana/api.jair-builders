<?php

use App\Http\Controllers\Admin\DataExportController;
use App\Http\Controllers\Admin\LookupController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StoreController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Catalog\BrandController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductImportController;
use App\Http\Controllers\Catalog\ProductPriceController;
use App\Http\Controllers\Catalog\SimilarProductController;
use App\Http\Controllers\Catalog\SupplierController;
use App\Http\Controllers\Customers\CustomerAccountController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\OwnerAuthorizationController;
use App\Http\Controllers\Purchasing\GoodsReceiptController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Reports\DashboardController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\HeldSaleController;
use App\Http\Controllers\Sales\PosQuoteController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sales\SaleReturnController;
use App\Http\Controllers\Sales\SaleVoidController;
use App\Http\Controllers\Stock\DamagedStockController;
use App\Http\Controllers\Stock\StockAdjustmentController;
use App\Http\Controllers\Stock\StockMovementController;
use App\Http\Controllers\Stock\StockTransferController;
use App\Http\Controllers\StoreSettingController;
use App\Http\Controllers\TimeClock\TimeClockController;
use App\Http\Controllers\TimeClock\TimeRecordController;
use App\Http\Middleware\EnsureSecretIsChanged;
use App\Http\Middleware\EnsureStoreAccess;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:sign-in')->name('login');
Route::post('login/pin', [AuthController::class, 'loginWithPin'])->middleware('throttle:sign-in')->name('login.pin');
Route::post('forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:6,1')->name('password.email');
Route::post('reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1')->name('password.update');

Route::middleware(['auth:sanctum', 'throttle:api', EnsureUserIsActive::class, EnsureSecretIsChanged::class, EnsureStoreAccess::class])->group(function (): void {
    Route::get('me', [AuthController::class, 'me'])->name('me');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::put('me/password', [AuthController::class, 'changePassword'])->middleware('throttle:secrets')->name('me.password');
    Route::put('me/pin', [AuthController::class, 'changePin'])->middleware('throttle:secrets')->name('me.pin');

    Route::post('authorizations', [OwnerAuthorizationController::class, 'store'])->middleware('throttle:30,1')->name('authorizations.store');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
    Route::get('brands', [BrandController::class, 'index'])->name('brands.index');
    Route::post('brands', [BrandController::class, 'store'])->name('brands.store');
    Route::patch('brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
    Route::delete('brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');
    Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');

    Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
    Route::post('products/import', [ProductImportController::class, 'store'])->middleware('throttle:heavy')->name('products.import');
    Route::get('products/similar', SimilarProductController::class)->name('products.similar');
    Route::post('products/{product}/price', [ProductPriceController::class, 'store'])->name('products.price');
    Route::apiResource('products', ProductController::class)->except('destroy');

    Route::get('stock/movements', [StockMovementController::class, 'index'])->name('stock.movements');
    Route::post('stock/adjustments', [StockAdjustmentController::class, 'store'])->name('stock.adjustments.store');
    Route::post('stock/damaged/{product}/restore', [DamagedStockController::class, 'restore'])->name('stock.damaged.restore');
    Route::post('stock/damaged/{product}/write-off', [DamagedStockController::class, 'writeOff'])->name('stock.damaged.write-off');

    Route::get('transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::post('transfers', [StockTransferController::class, 'store'])->name('transfers.store');
    Route::get('transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
    Route::post('transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
    Route::post('transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');

    Route::get('stores', [StoreController::class, 'index'])->name('stores.index');
    Route::post('stores', [StoreController::class, 'store'])->name('stores.store');
    Route::patch('stores/{store}', [StoreController::class, 'update'])->name('stores.update');

    Route::get('store', [StoreSettingController::class, 'show'])->name('store.show');

    Route::post('pos/quote', PosQuoteController::class)->name('pos.quote');
    Route::get('held-sales', [HeldSaleController::class, 'index'])->name('held-sales.index');
    Route::post('held-sales', [HeldSaleController::class, 'store'])->name('held-sales.store');
    Route::post('held-sales/{heldSale}/resume', [HeldSaleController::class, 'resume'])->name('held-sales.resume');
    Route::delete('held-sales/{heldSale}', [HeldSaleController::class, 'destroy'])->name('held-sales.destroy');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('sales', [SaleController::class, 'store'])->middleware('throttle:120,1')->name('sales.store');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::post('sales/{sale}/void', SaleVoidController::class)->name('sales.void');
    Route::post('sales/{sale}/returns', [SaleReturnController::class, 'store'])->name('sales.returns.store');

    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
    Route::patch('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
    Route::patch('customers/{customer}/credit', [CustomerAccountController::class, 'credit'])->name('customers.credit');
    Route::post('customers/{customer}/payments', [CustomerAccountController::class, 'payment'])->name('customers.payments.store');

    Route::get('purchase-orders/suggestions', [PurchaseOrderController::class, 'suggestions'])->name('purchase-orders.suggestions');
    Route::apiResource('purchase-orders', PurchaseOrderController::class)->except('destroy');
    Route::post('purchase-orders/{purchaseOrder}/receipts', [GoodsReceiptController::class, 'storeForOrder'])->name('purchase-orders.receipts.store');
    Route::post('goods-receipts', [GoodsReceiptController::class, 'storeDirect'])->name('goods-receipts.store');

    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::get('nav-counts', [DashboardController::class, 'navCounts'])->name('nav-counts');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');

    Route::get('time-clock', [TimeClockController::class, 'show'])->name('time-clock.show');
    Route::get('time-clock/entries', [TimeClockController::class, 'entries'])->name('time-clock.entries');
    Route::post('time-clock/punches', [TimeClockController::class, 'punch'])->middleware('throttle:20,1')->name('time-clock.punch');
    Route::get('time-records', [TimeRecordController::class, 'index'])->name('time-records.index');
    Route::get('time-records/today', [TimeRecordController::class, 'today'])->name('time-records.today');
    Route::get('time-records/{entry}', [TimeRecordController::class, 'show'])->whereNumber('entry')->name('time-records.show');
    Route::patch('time-records/{entry}', [TimeRecordController::class, 'update'])->name('time-records.update');

    Route::get('users', [UserController::class, 'index'])->name('users.index');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::patch('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
    Route::put('users/{user}/pin', [UserController::class, 'setPin'])->name('users.pin');

    Route::patch('settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('settings/numbering', [SettingsController::class, 'numbering'])->name('settings.numbering');
    Route::get('exports', [DataExportController::class, 'index'])->name('exports.index');
    Route::post('exports', [DataExportController::class, 'store'])->middleware('throttle:heavy')->name('exports.store');
    Route::get('exports/{export}/download', [DataExportController::class, 'download'])->name('exports.download');

    Route::get('lookups', [LookupController::class, 'index'])->name('lookups.index');
    Route::post('lookups/{list}', [LookupController::class, 'store'])->name('lookups.store');
    Route::put('lookups/{list}/order', [LookupController::class, 'reorder'])->name('lookups.reorder');
    Route::patch('lookups/{list}/{code}', [LookupController::class, 'update'])->name('lookups.update');
    Route::delete('lookups/{list}/{code}', [LookupController::class, 'destroy'])->name('lookups.destroy');

    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
    Route::patch('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
});

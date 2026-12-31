<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\CatalogReviewController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryColumnsController;
use App\Http\Controllers\InventoryCountController;
use App\Http\Controllers\InventoryMovementController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ProductAuditController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseAnalysisController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierDeliveryController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WorkspaceInsightsController;
use App\Http\Controllers\WorkspaceProfileController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Separate counters by operation so a product lookup cannot consume a login or export.
Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1,login')->name('login.store');
Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

Route::middleware('admin')->group(function () {
    Route::post('/profile', WorkspaceProfileController::class)->middleware('throttle:10,1,profile')->name('profile.update');
    Route::get('/session/remaining', [AuthController::class, 'remaining'])->name('session.remaining');
    Route::get('/notifications', [WorkspaceInsightsController::class, 'notifications'])->name('workspace.notifications');
    Route::get('/reports/monthly', [WorkspaceInsightsController::class, 'monthly'])->name('reports.monthly');
    Route::get('/workspace/activity', [WorkspaceInsightsController::class, 'activity'])->name('workspace.activity');
    Route::get('/workspace/alerts', [WorkspaceInsightsController::class, 'alerts'])->name('workspace.alerts');
    Route::get('/products/review', CatalogReviewController::class)->name('products.review');
    Route::view('/warehouse/camera', 'warehouse.camera')->name('warehouse.camera');
    Route::get('/products/scan', [ProductController::class, 'scan'])->middleware('throttle:90,1,scans')->name('products.scan');
    Route::get('/products/lookup', [ProductController::class, 'lookup'])
        ->middleware('throttle:60,1,lookups')
        ->name('products.lookup');
    Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('products.show');
    Route::get('/', [ProductController::class, 'index'])->name('dashboard');
    Route::get('/movements/export.csv', [InventoryMovementController::class, 'export'])->middleware('throttle:5,1,exports')->name('movements.export');
    Route::get('/movements', [InventoryMovementController::class, 'index'])->name('movements.index');
    Route::post('/movements', [InventoryMovementController::class, 'store'])->middleware('throttle:30,1,movements')->name('movements.store');
    Route::get('/stock-count', [InventoryCountController::class, 'index'])->name('stock-count.index');
    Route::post('/stock-count', [InventoryCountController::class, 'store'])->middleware('throttle:30,1,stock-count')->name('stock-count.store');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/columns.csv', InventoryColumnsController::class)->middleware('throttle:5,1,exports')->name('reports.columns');
    Route::get('/reports/products.xlsx', [ReportController::class, 'excel'])->middleware('throttle:5,1,exports')->name('reports.excel');

    Route::get('/warehouse/review', [ReservationController::class, 'review'])->name('reservations.review');
    Route::post('/warehouse/review/{reservation}', [ReservationController::class, 'endorse'])->whereNumber('reservation')->middleware('throttle:20,1,endorse')->name('reservations.endorse');
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservations', [ReservationController::class, 'store'])->middleware('throttle:20,1,reserve')->name('reservations.store');

    Route::middleware('inventory.role:admin')->group(function () {
        Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
        Route::get('/warehouse/ledger/{product}', [WarehouseController::class, 'ledger'])->name('warehouse.ledger');
        Route::get('/warehouse/receipt/{event}', [WarehouseController::class, 'receipt'])->whereNumber('event')->name('warehouse.receipt');
        Route::post('/reservations/{reservation}', [ReservationController::class, 'decide'])
            ->whereNumber('reservation')->middleware('throttle:30,1,decide')->name('reservations.decide');
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:2,10,backups')->name('backups.store');
        Route::get('/settings/diagnostics', [WorkspaceSettingsController::class, 'diagnostics'])->name('settings.diagnostics');
        Route::get('/settings', [WorkspaceSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [WorkspaceSettingsController::class, 'update'])->name('settings.update');
        Route::get('/stock-count/export.csv', [InventoryCountController::class, 'export'])
            ->middleware('throttle:5,1,exports')
            ->name('stock-count.export');
        Route::post('/operations/reconcile/{line}', [OperationsController::class, 'reconcile'])
            ->middleware('throttle:20,1,reconcile')->name('operations.reconcile');
        Route::get('/operations', [OperationsController::class, 'index'])->name('operations');
        Route::post('/purchases/{purchase}/cancel', [OperationsController::class, 'cancel'])->name('purchases.cancel');
        Route::post('/purchases/{purchase}/return/{line}', [OperationsController::class, 'returnGoods'])->name('purchases.return');
        Route::get('/purchases/plan', [PurchaseAnalysisController::class, 'plan'])->name('purchases.plan');
        Route::get('/purchases/performance', [PurchaseAnalysisController::class, 'performance'])->name('purchases.performance');
        Route::get('/purchases/costs/{product}', [PurchaseAnalysisController::class, 'costs'])->name('purchases.costs');
        Route::get('/inventory/abc', [PurchaseAnalysisController::class, 'abc'])->name('inventory.abc');
        Route::post('/settings/access/{access}/revoke', [WorkspaceSettingsController::class, 'revoke'])
            ->whereNumber('access')->middleware('throttle:15,1,revoke')->name('settings.revoke');
        Route::get('/purchases/export.csv', [PurchaseOrderController::class, 'export'])->middleware('throttle:5,1,exports')->name('purchases.export');
        Route::get('/purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index');
        Route::get('/purchases/create', [PurchaseOrderController::class, 'create'])->name('purchases.create');
        Route::post('/purchases', [PurchaseOrderController::class, 'store'])->middleware('throttle:20,1,purchases')->name('purchases.store');
        Route::get('/purchases/{purchase}', [PurchaseOrderController::class, 'show'])->name('purchases.show');
        Route::post('/purchases/{purchase}/receive', [PurchaseOrderController::class, 'receive'])->middleware('throttle:30,1,receipts')->name('purchases.receive');
        Route::get('/product-audits/export.csv', [ProductAuditController::class, 'export'])
            ->middleware('throttle:5,1,exports')
            ->name('product-audits.export');
        Route::get('/product-audits', [ProductAuditController::class, 'index'])->name('product-audits.index');
        Route::post('/stock-count/{count}/approve', [InventoryCountController::class, 'approve'])
            ->middleware('throttle:30,1,stock-count')
            ->name('stock-count.approve');
        Route::post('/stock-count/{count}/reject', [InventoryCountController::class, 'reject'])
            ->middleware('throttle:30,1,stock-count')
            ->name('stock-count.reject');

        Route::get('/products/import/template.xlsx', [ProductController::class, 'template'])
            ->middleware('throttle:10,1,product-template')->name('products.template');
        Route::match(['get', 'post'], '/products/import', [ProductController::class, 'import'])->middleware('throttle:10,1,product-import')->name('products.import');
        Route::post('/products', [ProductController::class, 'store'])->middleware('throttle:20,1,catalog')->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('throttle:20,1,catalog')->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('throttle:10,1,deletes')->name('products.destroy');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->middleware('throttle:20,1,catalog')->name('categories.store');
        Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->middleware('throttle:20,1,catalog')->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('throttle:10,1,deletes')->name('categories.destroy');

        Route::get('/supplier-deliveries', [SupplierDeliveryController::class, 'adminIndex'])->name('supplier-deliveries.index');
        Route::get('/supplier-deliveries/export.csv', [SupplierDeliveryController::class, 'adminExport'])->middleware('throttle:5,1,exports')->name('supplier-deliveries.export');
        Route::get('/supplier-deliveries/{delivery}', [SupplierDeliveryController::class, 'adminShow'])->name('supplier-deliveries.show');
        Route::post('/supplier-deliveries/{delivery}/items/{item}/approve-product', [SupplierDeliveryController::class, 'approveProductProposal'])->middleware('throttle:20,1,supplier-deliveries')->name('supplier-deliveries.items.approve-product');
        Route::post('/supplier-deliveries/{delivery}/items/{item}/approve', [SupplierDeliveryController::class, 'approveQuantity'])->middleware('throttle:30,1,delivery-approvals')->name('supplier-deliveries.items.approve');
        Route::post('/supplier-deliveries/{delivery}/items/{item}/return', [SupplierDeliveryController::class, 'returnItem'])->middleware('throttle:20,1,supplier-deliveries')->name('supplier-deliveries.items.return');
        Route::post('/supplier-deliveries/{delivery}/items/{item}/close-missing', [SupplierDeliveryController::class, 'closeMissing'])->middleware('throttle:20,1,supplier-deliveries')->name('supplier-deliveries.items.close-missing');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('throttle:20,1,catalog')->name('suppliers.store');
        Route::post('/suppliers/{supplier}/portal-access', [SupplierController::class, 'portalAccess'])->middleware('throttle:10,1,accounts')->name('suppliers.portal-access');
        Route::patch('/suppliers/{supplier}/portal-access/status', [SupplierController::class, 'togglePortalAccess'])->middleware('throttle:10,1,accounts')->name('suppliers.portal-access.status');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('throttle:20,1,catalog')->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('throttle:10,1,deletes')->name('suppliers.destroy');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/activity', [UserController::class, 'activity'])->name('users.activity');
        Route::post('/users/{user}/revoke', [UserController::class, 'revoke'])->middleware('throttle:10,1,accounts')->name('users.revoke');
        Route::post('/users', [UserController::class, 'store'])->middleware('throttle:10,1,accounts')->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('throttle:10,1,accounts')->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('throttle:10,1,accounts')->name('users.status');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('throttle:10,1,accounts')->name('users.destroy');
    });
});

Route::middleware(['admin', 'inventory.role:supplier'])
    ->prefix('supplier')
    ->name('supplier.')
    ->group(function (): void {
        Route::post('/profile', WorkspaceProfileController::class)->middleware('throttle:10,1,profile')->name('profile.update');
        Route::get('/', [SupplierDeliveryController::class, 'index'])->name('dashboard');
        Route::get('/products/lookup', [SupplierDeliveryController::class, 'productLookup'])
            ->middleware('throttle:60,1,lookups')
            ->name('products.lookup');
        Route::get('/deliveries/create', [SupplierDeliveryController::class, 'create'])->name('deliveries.create');
        Route::post('/deliveries', [SupplierDeliveryController::class, 'store'])
            ->middleware('throttle:20,1,deliveries')
            ->name('deliveries.store');
        Route::get('/deliveries/{delivery}', [SupplierDeliveryController::class, 'show'])->name('deliveries.show');
        Route::post('/deliveries/{delivery}/items/{item}/resubmit', [SupplierDeliveryController::class, 'resubmit'])
            ->middleware('throttle:20,1,deliveries')
            ->name('deliveries.items.resubmit');
    });

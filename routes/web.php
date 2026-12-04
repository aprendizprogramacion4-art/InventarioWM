<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\InventoryMovementController;
use App\Http\Controllers\InventoryCountController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\ProductAuditController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\UserController;

Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

Route::middleware('admin')->group(function () {
    Route::get('/products/lookup', [ProductController::class, 'lookup'])
        ->middleware('throttle:60,1')
        ->name('products.lookup');
    Route::get('/', [ProductController::class, 'index'])->name('dashboard');
    Route::get('/movements/export.csv', [InventoryMovementController::class, 'export'])->middleware('throttle:5,1')->name('movements.export');
    Route::get('/movements', [InventoryMovementController::class, 'index'])->name('movements.index');
    Route::post('/movements', [InventoryMovementController::class, 'store'])->middleware('throttle:30,1')->name('movements.store');
    Route::get('/stock-count', [InventoryCountController::class, 'index'])->name('stock-count.index');
    Route::post('/stock-count', [InventoryCountController::class, 'store'])->middleware('throttle:30,1')->name('stock-count.store');
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/products.xlsx', [ReportController::class, 'excel'])->middleware('throttle:5,1')->name('reports.excel');

    Route::middleware('inventory.role:admin')->group(function () {
        Route::get('/purchases/export.csv', [PurchaseOrderController::class, 'export'])->middleware('throttle:5,1')->name('purchases.export');
        Route::get('/purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index');
        Route::get('/purchases/create', [PurchaseOrderController::class, 'create'])->name('purchases.create');
        Route::post('/purchases', [PurchaseOrderController::class, 'store'])->middleware('throttle:20,1')->name('purchases.store');
        Route::get('/purchases/{purchase}', [PurchaseOrderController::class, 'show'])->name('purchases.show');
        Route::post('/purchases/{purchase}/receive', [PurchaseOrderController::class, 'receive'])->middleware('throttle:30,1')->name('purchases.receive');
        Route::get('/product-audits', [ProductAuditController::class, 'index'])->name('product-audits.index');

        Route::post('/products', [ProductController::class, 'store'])->middleware('throttle:20,1')->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->middleware('throttle:20,1')->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->middleware('throttle:10,1')->name('products.destroy');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->middleware('throttle:20,1')->name('categories.store');
        Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->middleware('throttle:20,1')->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->middleware('throttle:10,1')->name('categories.destroy');

        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::post('/suppliers', [SupplierController::class, 'store'])->middleware('throttle:20,1')->name('suppliers.store');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->middleware('throttle:20,1')->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->middleware('throttle:10,1')->name('suppliers.destroy');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->middleware('throttle:10,1')->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('throttle:10,1')->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('throttle:10,1')->name('users.status');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('throttle:10,1')->name('users.destroy');
    });
});

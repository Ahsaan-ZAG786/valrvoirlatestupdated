<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\OrdersController;
use App\Http\Controllers\Admin\PlaceholderController;
use App\Http\Controllers\Admin\ProductsController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;
// Storefront (exact static HTML frontend)
Route::get('/', [StoreController::class, 'index'])->name('storefront');
Route::get('/storefront/index.html', [StoreController::class, 'index']);

// Public Storefront APIs
Route::prefix('api/store')->group(function () {
    Route::get('/catalog', [StoreController::class, 'catalog']);
    Route::get('/products/{handle}', [StoreController::class, 'product']);
    Route::get('/config', [StoreController::class, 'config']);
    Route::post('/checkout', [StoreController::class, 'checkout']);
});


// Admin Auth
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Protected Admin Panel & Admin APIs
Route::middleware(["auth:admin", \App\Http\Middleware\RequireManager::class])->group(function () {
    Route::get('/admin', [DashboardController::class, 'index'])->name('admin.overview');

    Route::get('/admin/orders', [OrdersController::class, 'index'])->name('admin.orders');
    Route::get('/admin/orders/{order}', [OrdersController::class, 'show'])->name('admin.orders.show');
    Route::post('/admin/orders/{order}/actions', [OrdersController::class, 'action'])->name('admin.orders.action');
    Route::post('/api/admin/orders/{order}/actions', [OrdersController::class, 'action']);

    // Products & Media
    Route::get('/admin/products', [ProductsController::class, 'index'])->name('admin.products');
    Route::get('/admin/products/new', [ProductsController::class, 'create'])->name('admin.products.new');
    Route::get('/admin/products/{product}', [ProductsController::class, 'edit'])->name('admin.products.edit');

    Route::get('/api/admin/products/{product}', [ProductsController::class, 'showJson']);
    Route::post('/api/admin/products', [ProductsController::class, 'store']);
    Route::patch('/api/admin/products/{product}', [ProductsController::class, 'update']);
    Route::delete('/api/admin/products/{product}', [ProductsController::class, 'destroy']);
    Route::post('/api/admin/products/{product}/duplicate', [ProductsController::class, 'duplicate']);
    Route::post('/api/admin/products/bulk', [ProductsController::class, 'bulk']);
    Route::post('/api/admin/media', [ProductsController::class, 'uploadMedia']);
    Route::delete('/api/admin/media/{media}', [ProductsController::class, 'deleteMedia']);

    // Inventory
    Route::get('/admin/inventory', [InventoryController::class, 'index'])->name('admin.inventory');
    Route::get('/admin/inventory/export', [InventoryController::class, 'export'])->name('admin.inventory.export');
    Route::post('/api/admin/inventory/adjust', [InventoryController::class, 'adjust']);
    Route::get('/api/admin/inventory/history', [InventoryController::class, 'history']);

    // Settings
    Route::get('/admin/settings', [SettingsController::class, 'index'])->name('admin.settings');
    Route::put('/api/admin/settings/{key}', [SettingsController::class, 'update']);

    // Placeholder sections
    Route::get('/admin/{section}', [PlaceholderController::class, 'section'])
        ->where('section', 'collections|customers|discounts|pages|blog|theme|media|analytics');
    
});

<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CategoryController;
use App\Http\Controllers\Web\CustomerOrderController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DispensingController;
use App\Http\Controllers\Web\MachineController;
use App\Http\Controllers\Web\MachineErrorController;
use App\Http\Controllers\Web\MachineReportController;
use App\Http\Controllers\Web\MachineSlotController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\OrderController;
use App\Http\Controllers\Web\ProductController;
use App\Http\Controllers\Web\TelemetryController;
use App\Http\Controllers\Web\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('auth.login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

// ========== PUBLIC CUSTOMER ORDER PAGE ==========
Route::prefix('order')->name('customer.order.')->group(function (): void {
    Route::get('/', [CustomerOrderController::class, 'index'])
        ->name('index');
    Route::get('/catalog', [CustomerOrderController::class, 'catalog'])
        ->name('catalog');
    Route::post('/', [CustomerOrderController::class, 'store'])
        ->name('store');
    Route::post('/{orderCode}/pay-simulate', [CustomerOrderController::class, 'simulatePayment'])
        ->name('pay-simulate');
    Route::post('/{orderCode}/dispense', [CustomerOrderController::class, 'startDispense'])
        ->name('dispense');
    Route::get('/{orderCode}/status', [CustomerOrderController::class, 'status'])
        ->name('status');
});

Route::middleware('auth')->group(function (): void {

    // ========== SEMUA ROLE YANG LOGIN ==========
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/notifications/feed', [NotificationController::class, 'index'])
        ->name('notifications.feed');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    // ========== ADMIN + OPERATOR: produk, kategori, slot & stok ==========
    Route::middleware('role:admin,operator')->group(function (): void {

        // CRUD KATEGORI
        Route::get('/categories', [CategoryController::class, 'index'])
            ->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])
            ->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])
            ->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
            ->name('categories.destroy');

        // CRUD PRODUK
        Route::get('/products', [ProductController::class, 'index'])
            ->name('products.index');
        Route::post('/products', [ProductController::class, 'store'])
            ->name('products.store');
        Route::put('/products/{product}', [ProductController::class, 'update'])
            ->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])
            ->name('products.destroy');

        // SLOT & STOCK: pilih mesin
        Route::get('/stock-slots', [MachineSlotController::class, 'index'])
            ->name('stock-slots.index');

        // SLOT & STOCK: detail mesin terpilih
        Route::get('/stock-slots/machines/{machine}', [MachineSlotController::class, 'showMachine'])
            ->name('stock-slots.machine');

        // Tambah slot khusus mesin terpilih
        Route::post('/stock-slots/machines/{machine}', [MachineSlotController::class, 'storeForMachine'])
            ->name('stock-slots.machine.store');

        // Edit, restok, dan hapus slot yang sudah ada
        Route::put('/stock-slots/{slot}', [MachineSlotController::class, 'update'])
            ->name('stock-slots.update');
        Route::post('/stock-slots/{slot}/restock', [MachineSlotController::class, 'restock'])
            ->name('stock-slots.restock');
        Route::delete('/stock-slots/{slot}', [MachineSlotController::class, 'destroy'])
            ->name('stock-slots.destroy');
    });

    // ========== ADMIN + TEKNISI: mesin, telemetry, machine error ==========
    // Route::middleware('role:admin,technician')->group(function (): void {

        // CRUD MESIN
        Route::get('/machines', [MachineController::class, 'index'])
            ->name('machines.index');
        Route::post('/machines', [MachineController::class, 'store'])
            ->name('machines.store');
        Route::put('/machines/{machine}', [MachineController::class, 'update'])
            ->name('machines.update');
        Route::delete('/machines/{machine}', [MachineController::class, 'destroy'])
            ->name('machines.destroy');

        // Data telemetry
        Route::get('/telemetry', [TelemetryController::class, 'index'])
            ->name('telemetry.index');

        // Data error mesin
        Route::get('/machine-errors', [MachineErrorController::class, 'index'])
            ->name('machine-errors.index');
        Route::post(
            '/machine-errors/{machineError}/resolve',
            [MachineErrorController::class, 'resolve']
        )->name('machine-errors.resolve');
    });

    // ========== ADMIN + OPERATOR + TEKNISI: log dispensing ==========
    Route::middleware('role:admin,operator,technician')->group(function (): void {
        Route::get('/dispensing', [DispensingController::class, 'index'])
            ->name('dispensing.index');

        // Laporan per mesin: alert, restok, masa simpan
        Route::get('/machine-reports', [MachineReportController::class, 'index'])
            ->name('machine-reports.index');
    });

    // ========== ADMIN + OWNER: penjualan & keuangan ==========
    Route::middleware('role:admin,owner')->group(function (): void {
        Route::get('/orders', [OrderController::class, 'index'])
            ->name('orders.index');
    });

    // ========== ADMIN SAJA: kelola user ==========
    Route::middleware('role:admin')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])
            ->name('users.index');
        Route::post('/users', [UserController::class, 'store'])
            ->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])
            ->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->name('users.destroy');
    });

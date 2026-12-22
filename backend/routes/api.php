<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DispenseController;
use App\Http\Controllers\Api\MachineController;
use App\Http\Controllers\Api\MachineSlotController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductCategoryController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\DispenseReconciliationController;
use App\Http\Controllers\Api\MqttIngestController;
use App\Http\Controllers\Api\MachineErrorController;
use App\Http\Controllers\Api\RestockController;

Route::prefix('v1')->group(function (): void {
    Route::post('/mqtt/ingest', MqttIngestController::class);
    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    */

    Route::prefix('auth')->group(function (): void {
        Route::post('/login', [
            AuthController::class,
            'login',
        ]);

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/logout', [
                AuthController::class,
                'logout',
            ]);

            Route::get('/me', [
                AuthController::class,
                'me',
            ]);
        });
    });

    /*
|--------------------------------------------------------------------------
| Payment
|--------------------------------------------------------------------------
*/

    Route::post('/payments/simulate', [
        PaymentController::class,
        'simulate',
    ]);

    Route::post('/payments/{payment}/confirm-dispense', [
        PaymentController::class,
        'confirmDispense',
    ]);

    /*
    |--------------------------------------------------------------------------
    | PUBLIC / KIOSK API
    |--------------------------------------------------------------------------
    */

    // Inventory for kiosk
    Route::get('/inventory', [
        InventoryController::class,
        'index',
    ]);
    // Product catalog for kiosk
    Route::get('/products', [
        ProductController::class,
        'index',
    ]);

    // Create order from kiosk
    Route::post('/orders', [
        OrderController::class,
        'store',
    ]);

    /*
    |--------------------------------------------------------------------------
    | PROTECTED API
    |--------------------------------------------------------------------------
    */

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post(
            '/dispenses/{dispense}/reconcile',
            [DispenseReconciliationController::class, 'store']
        )->middleware('role:admin');
        // Categories
        Route::get('/categories', [
            ProductCategoryController::class,
            'index',
        ])->middleware('role:admin,technician,operator');

        Route::post('/categories', [
            ProductCategoryController::class,
            'store',
        ])->middleware('role:admin,operator');

        Route::get('/categories/{category}', [
            ProductCategoryController::class,
            'show',
        ])->middleware('role:admin,technician,operator');

        Route::put('/categories/{category}', [
            ProductCategoryController::class,
            'update',
        ])->middleware('role:admin,operator');

        Route::delete('/categories/{category}', [
            ProductCategoryController::class,
            'destroy',
        ])->middleware('role:admin');

        // Product management
        Route::post('/products', [
            ProductController::class,
            'store',
        ])->middleware('role:admin,operator');

        Route::get('/products/{product}', [
            ProductController::class,
            'show',
        ])->middleware('role:admin,technician,operator');

        Route::put('/products/{product}', [
            ProductController::class,
            'update',
        ])->middleware('role:admin,operator');

        Route::delete('/products/{product}', [
            ProductController::class,
            'destroy',
        ])->middleware('role:admin');

        // Machines
        Route::get('/machines', [
            MachineController::class,
            'index',
        ])->middleware('role:admin,technician,operator');

        Route::post('/machines', [
            MachineController::class,
            'store',
        ])->middleware('role:admin');

        Route::get('/machines/{machine}', [
            MachineController::class,
            'show',
        ])->middleware('role:admin,technician,operator');

        Route::put('/machines/{machine}', [
            MachineController::class,
            'update',
        ])->middleware('role:admin');

        Route::delete('/machines/{machine}', [
            MachineController::class,
            'destroy',
        ])->middleware('role:admin');

        // Machine slots
        Route::scopeBindings()->group(function (): void {


            Route::get('/machines/{machine}/slots', [
                MachineSlotController::class,
                'index',
            ])->middleware('role:admin,technician,operator');

            Route::post('/machines/{machine}/slots', [
                MachineSlotController::class,
                'store',
            ])->middleware('role:admin,operator');

            Route::get('/machines/{machine}/slots/{slot}', [
                MachineSlotController::class,
                'show',
            ])->middleware('role:admin,technician,operator');

            Route::put('/machines/{machine}/slots/{slot}', [
                MachineSlotController::class,
                'update',
            ])->middleware('role:admin,operator');

            Route::delete('/machines/{machine}/slots/{slot}', [
                MachineSlotController::class,
                'destroy',
            ])->middleware('role:admin');

            Route::patch('/machines/{machine}/slots/{slot}/stock', [
                MachineSlotController::class,
                'updateStock',
            ])->middleware('role:admin,operator');

            Route::post(
                '/machines/{machine}/slots/{slot}/restocks',
                [RestockController::class, 'store']
            )->middleware('role:admin,operator');
        });

        // Machine Alert History
        Route::get(
            '/machines/{machine}/alerts',
            [MachineErrorController::class, 'index']
        )->middleware('role:admin,technician');

        Route::patch(
            '/machines/{machine}/alerts/{alert}/resolve',
            [MachineErrorController::class, 'resolve']
        )->middleware('role:admin,technician');

        // Restock History
        Route::get(
            '/machines/{machine}/restocks',
            [RestockController::class, 'index']
        )->middleware('role:admin,technician,operator');

        // Shelf life per slot batch
        Route::get(
            '/machines/{machine}/shelf-life',
            [RestockController::class, 'shelfLife']
        )->middleware('role:admin,technician,operator');

        // Order management
        // Order management (data penjualan: hanya admin & owner)
        Route::get('/orders', [
            OrderController::class,
            'index',
        ])->middleware('role:admin,owner');

        Route::get('/orders/{order}', [
            OrderController::class,
            'show',
        ])->middleware('role:admin,owner');

        // Dispense result
        // Route::post('/dispenses/{dispense}/complete', [
        //     DispenseController::class,
        //     'complete',
        // ])->middleware('role:admin,operator');

        // Route::post('/dispenses/{dispense}/fail', [
        //     DispenseController::class,
        //     'fail', 
        // ])->middleware('role:admin,operator');
    });
});

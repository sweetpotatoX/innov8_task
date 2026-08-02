<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\ShipmentController;

// Public authentication routes
Route::middleware('throttle:api')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

// Protected routes using Sanctum SPA authentication
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    
    Route::post('/reservations', [ReservationController::class, 'store']);
    Route::post('/reservations/{id}/partial-ship', [ReservationController::class, 'partialShip']);
    Route::delete('/reservations/{id}', [ReservationController::class, 'destroy']);
    
    Route::post('/shipments', [ShipmentController::class, 'store']);
    Route::post('/shipments/all', [ShipmentController::class, 'shipAll']);
    Route::post('/shipments/{id}/delivered', [ShipmentController::class, 'markDelivered']);
    
    Route::post('/inventory/transfer', [\App\Http\Controllers\Api\InventoryController::class, 'transfer']);
});

// External Webhook Route (No Auth Required)
Route::post('/webhooks/shipping/delivery', [\App\Http\Controllers\Api\WebhookController::class, 'handleDelivery'])->middleware('throttle:webhook');

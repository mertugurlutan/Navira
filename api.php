<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\VehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // tenant.token: firma veritabanına geçer, sonra auth:sanctum oturumu doğrular
    Route::middleware(['tenant.token', 'auth:sanctum', \App\Http\Middleware\ActiveUser::class])->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('jobs', [JobController::class, 'index']);
        Route::post('jobs', [JobController::class, 'store']);
        Route::post('jobs/{id}/assign', [JobController::class, 'assign']);
        Route::post('jobs/{id}/status', [JobController::class, 'status']);

        Route::get('drivers', [DriverController::class, 'index']);
        Route::post('drivers', [DriverController::class, 'store']);
        Route::put('drivers/{id}', [DriverController::class, 'update']);
        Route::delete('drivers/{id}', [DriverController::class, 'destroy']);

        Route::get('vehicles', [VehicleController::class, 'index']);
        Route::post('vehicles', [VehicleController::class, 'store']);
        Route::put('vehicles/{id}', [VehicleController::class, 'update']);
        Route::delete('vehicles/{id}', [VehicleController::class, 'destroy']);
    });
});

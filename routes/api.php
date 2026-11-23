<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:eventhub')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->name('api.public.register');
    Route::post('/login', [AuthController::class, 'login'])->name('api.public.login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [ProfileController::class, 'show']);
        Route::match(['patch', 'post'], '/me', [ProfileController::class, 'update']);
    });
});

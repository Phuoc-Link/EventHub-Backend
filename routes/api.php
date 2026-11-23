<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:eventhub')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->name('api.public.register');
    Route::post('/login', [AuthController::class, 'login'])->name('api.public.login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [ProfileController::class, 'show']);
        Route::match(['patch', 'post'], '/me', [ProfileController::class, 'update']);
        Route::get('/me/events', [EventController::class, 'owned']);
        Route::get('/events', [EventController::class, 'index']);
        Route::post('/events', [EventController::class, 'store']);
        Route::get('/events/{event}', [EventController::class, 'show'])->whereNumber('event');
        Route::match(['patch', 'post'], '/events/{event}', [EventController::class, 'update'])->whereNumber('event');
    });
});

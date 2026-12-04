<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PlaceAutocompleteController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:eventhub')->group(function (): void {
    // Đăng ký và đăng nhập là hai API công khai, giới hạn request theo IP.
    Route::post('/register', [AuthController::class, 'register'])->name('api.public.register');
    Route::post('/login', [AuthController::class, 'login'])->name('api.public.login');

    Route::middleware('auth:sanctum')->group(function (): void {
        // Nhóm hồ sơ yêu cầu Bearer token. Hai phương thức cập nhật dùng chung một luồng xử lý.
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [ProfileController::class, 'show']);
        Route::match(['patch', 'post'], '/me', [ProfileController::class, 'update']);

        // Nhóm sự kiện tách danh sách của chủ khỏi danh sách khám phá.
        Route::get('/me/events', [EventController::class, 'owned']);
        Route::get('/events', [EventController::class, 'index']);
        Route::post('/events', [EventController::class, 'store']);
        Route::get('/events/{event}', [EventController::class, 'show'])->whereNumber('event');
        Route::match(['patch', 'post'], '/events/{event}', [EventController::class, 'update'])->whereNumber('event');
        Route::delete('/events/{event}', [EventController::class, 'destroy'])->whereNumber('event');
        Route::post('/places/autocomplete', PlaceAutocompleteController::class);

        // Mỗi tài khoản thao tác với đăng ký của mình. Danh sách người đăng ký chỉ dành cho chủ sự kiện.
        Route::get('/me/registrations', [RegistrationController::class, 'mine']);
        Route::post('/schedules/{schedule}/registration', [RegistrationController::class, 'store'])->whereNumber('schedule');
        Route::patch('/schedules/{schedule}/registration', [RegistrationController::class, 'cancel'])->whereNumber('schedule');
        Route::get('/schedules/{schedule}/registrations', [RegistrationController::class, 'participants'])->whereNumber('schedule');

        // Hộp thông báo và thao tác đánh dấu đã đọc thuộc về tài khoản đang đăng nhập.
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
    });
});

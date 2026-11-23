<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dọn token đã hết hạn ít nhất 24 giờ. Sanctum kiểm tra hạn token mỗi khi xác thực.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

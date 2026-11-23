<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('eventhub', function (Request $request): Limit {
            // Dùng chung bộ đếm theo IP cho route công khai và theo ID tài khoản cho route đã xác thực.
            $userId = $request->routeIs('api.public.*') ? null : $request->user()?->getAuthIdentifier();
            $key = $userId === null ? 'ip:'.$request->ip() : 'user:'.$userId;

            return Limit::perMinute(config('eventhub.api_rate_limit_per_minute'))->by($key);
        });
    }
}

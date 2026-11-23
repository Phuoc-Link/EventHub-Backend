<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class AuthService
{
    public function register(array $data): User
    {
        try {
            // Model User tự băm mật khẩu trước khi ghi vào cơ sở dữ liệu.
            return User::query()->create([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);
        } catch (QueryException $exception) {
            $driverError = $exception->errorInfo;

            // Hai yêu cầu đồng thời có thể cùng vượt qua bước kiểm tra email trùng.
            // Chỉ chuyển lỗi từ chỉ mục users_email_unique thành lỗi nhập liệu.
            if ((int) ($driverError[1] ?? 0) !== 1062 ||
                ! preg_match("/['\x60](?:[^'\x60]+\\.)?users_email_unique['\x60]\\s*$/", $driverError[2] ?? '')) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => __('validation.attributes.email')]),
            ]);
        }
    }

    /**
     * @return array{user: User, token: NewAccessToken}|null
     */
    public function login(array $credentials, string $ip): ?array
    {
        $email = $credentials['email'];
        // Mỗi cặp email đã chuẩn hóa và địa chỉ IP có một bộ đếm đăng nhập sai riêng.
        $key = 'login:'.hash('sha256', $email.'|'.$ip);

        if (RateLimiter::tooManyAttempts($key, config('eventhub.login_max_attempts', 10))) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
        }

        // Giữ thời gian phản hồi tối thiểu khi đăng nhập sai để khó đoán email có tồn tại.
        $user = (new Timebox)->call(function (Timebox $timebox) use ($email, $credentials): ?User {
            $user = User::query()->where('email', $email)->first();

            if (! $user || ! Hash::check($credentials['password'], $user->password)) {
                return null;
            }

            $timebox->returnEarly();

            return $user;
        }, 200_000);

        if (! $user) {
            // Yêu cầu đã qua kiểm tra định dạng. Chỉ tăng bộ đếm khi sai email hoặc mật khẩu.
            RateLimiter::hit($key, config('eventhub.login_decay_seconds', 60));

            return null;
        }

        // Đăng nhập thành công cấp token riêng có hạn 30 ngày và đặt lại bộ đếm sai.
        $token = $user->createToken('mobile', ['*'], now('UTC')->addDays(30));
        RateLimiter::clear($key);

        return ['user' => $user, 'token' => $token];
    }
}

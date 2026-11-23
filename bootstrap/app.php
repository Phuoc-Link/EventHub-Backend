<?php

use App\Http\Responses\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$isApiRequest = static fn (Request $request): bool => $request->is('api', 'api/*');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($isApiRequest): void {
        // Với API, thiếu xác thực sẽ đi vào luồng trả lỗi JSON 401.
        $middleware->redirectGuestsTo(fn (Request $request) => $isApiRequest($request) ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions) use ($isApiRequest): void {
        $exceptions->render(function (Throwable $exception, Request $request) use ($isApiRequest): ?JsonResponse {
            // Giao lại cho Laravel nếu ngoài API hoặc lỗi nghiệp vụ đã kèm phản hồi.
            if ($isApiRequest($request) === false || $exception instanceof HttpResponseException) {
                return null;
            }

            if ($exception instanceof ValidationException) {
                return ApiResponse::error('VALIDATION_FAILED', 'Dữ liệu gửi lên không hợp lệ.', 422, $exception->errors());
            }

            $status = match (true) {
                $exception instanceof AuthenticationException => 401,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            [$code, $message] = match ($status) {
                400 => ['BAD_REQUEST', 'Yêu cầu không hợp lệ.'],
                401 => ['UNAUTHENTICATED', 'Vui lòng đăng nhập để tiếp tục.'],
                403 => ['FORBIDDEN', 'Bạn không có quyền thực hiện thao tác này.'],
                404 => ['NOT_FOUND', 'Không tìm thấy dữ liệu được yêu cầu.'],
                405 => ['METHOD_NOT_ALLOWED', 'Phương thức này không được hỗ trợ.'],
                413 => ['PAYLOAD_TOO_LARGE', 'Dữ liệu gửi lên vượt quá dung lượng cho phép.'],
                422 => ['VALIDATION_FAILED', 'Dữ liệu gửi lên không hợp lệ.'],
                429 => ['TOO_MANY_REQUESTS', 'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.'],
                default => $status >= 500
                    ? ['INTERNAL_ERROR', 'Đã xảy ra lỗi. Vui lòng thử lại sau.']
                    : ['HTTP_ERROR', 'Không thể xử lý yêu cầu.'],
            };

            // Giữ các header như Retry-After của 429 và Allow của 405.
            $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];

            return ApiResponse::error($code, $message, $status, headers: $headers);
        });
    })->create();

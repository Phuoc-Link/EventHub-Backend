<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

final class ApiResponse
{
    // Hợp đồng chung cho các danh sách phân trang.
    public const PER_PAGE = 20;

    public static function success(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status);
    }

    public static function paginated(LengthAwarePaginator $paginator, callable $transform, array $query = []): JsonResponse
    {
        // Giữ tiêu chí tìm kiếm và lọc khi người dùng chuyển trang.
        $paginator->appends($query);

        $currentPage = $paginator->currentPage();
        $lastPage = $paginator->lastPage();

        // Trang vượt phạm vi vẫn trả thông tin phân trang để ứng dụng xử lý.
        $outOfRange = $currentPage > $lastPage;

        return response()->json([
            'data' => $outOfRange ? [] : $paginator->getCollection()->map($transform)->values(),
            'meta' => [
                'current_page' => $currentPage,
                'per_page' => $paginator->perPage(),
                'last_page' => $lastPage,
                'total' => $paginator->total(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($lastPage),
                'prev' => $outOfRange ? null : $paginator->previousPageUrl(),
                'next' => $outOfRange ? null : $paginator->nextPageUrl(),
            ],
        ]);
    }

    public static function error(string $code, string $message, int $status, array $errors = [], array $headers = []): JsonResponse
    {
        $body = ['code' => $code, 'message' => $message];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status, $headers);
    }
}

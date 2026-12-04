<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Notifications\MarkNotificationReadRequest;
use App\Http\Resources\V1\NotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Notification;
use App\Services\NotificationReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationReadService $reader) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'required', 'integer', 'min:1']]);
        $notifications = $this->reader->paginate($request->user(), (int) ($data['page'] ?? 1));

        return ApiResponse::paginated(
            $notifications,
            fn (Notification $notification) => NotificationResource::make($notification)->resolve($request),
        );
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return ApiResponse::success(['unread_count' => $this->reader->unreadCount($request->user())]);
    }

    public function markAllRead(MarkNotificationReadRequest $request): JsonResponse
    {
        return ApiResponse::success(['unread_count' => $this->reader->markAllRead($request->user())]);
    }

    public function markRead(MarkNotificationReadRequest $request, string $id): JsonResponse
    {
        $notification = $this->reader->markRead($request->user(), $id);

        return ApiResponse::success(NotificationResource::make($notification)->resolve($request));
    }
}

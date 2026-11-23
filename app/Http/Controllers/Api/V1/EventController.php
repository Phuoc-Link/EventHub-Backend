<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Events\DeleteEventRequest;
use App\Http\Requests\V1\Events\ListEventsRequest;
use App\Http\Requests\V1\Events\StoreEventRequest;
use App\Http\Requests\V1\Events\UpdateEventRequest;
use App\Http\Responses\ApiResponse;
use App\Services\EventReadService;
use App\Services\EventService;
use App\Support\BusinessClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function __construct(
        private readonly EventReadService $reader,
        private readonly EventService $writer,
        private readonly BusinessClock $clock,
    ) {}

    public function index(ListEventsRequest $request): JsonResponse
    {
        $events = $this->reader->discover($request->filters($this->clock));

        // Link chuyển trang giữ bộ lọc gốc, gồm ngày ở dạng DD-MM-YYYY.
        return ApiResponse::paginated($events, fn (array $event) => $event, $request->only(['q', 'status', 'start_date', 'end_date']));
    }

    public function owned(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'required', 'integer', 'min:1']]);
        $events = $this->reader->owned($request->user(), (int) ($data['page'] ?? 1));

        return ApiResponse::paginated($events, fn (array $event) => $event);
    }

    public function show(Request $request, string $event): JsonResponse
    {
        return ApiResponse::success($this->reader->detail($request->user(), $event));
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $user = $request->user();
        $event = $this->writer->create($user, $request->eventData($this->clock));

        // Đọc lại sau khi lưu để phản hồi có đủ lịch, số chỗ và quyền thao tác.
        return ApiResponse::success($this->reader->detail($user, $event->getKey()), 201);
    }

    public function update(UpdateEventRequest $request, string $event): JsonResponse
    {
        $user = $request->user();
        if ($request->isCancellation()) {
            $now = $this->writer->cancel($user, $event);

            return ApiResponse::success($this->reader->detail($user, $event, $now));
        }

        // Service kiểm tra quyền sở hữu và phiên bản trong transaction trước khi ghi.
        $updated = $this->writer->update($user, $event, $request->eventData($this->clock));

        return ApiResponse::success($this->reader->detail($user, $updated->getKey()));
    }

    public function destroy(DeleteEventRequest $request, string $event): JsonResponse
    {
        $this->writer->delete($request->user(), $event);

        return ApiResponse::success(null);
    }
}

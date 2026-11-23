<?php

namespace App\Http\Resources\V1;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\EventState;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/** @mixin Event */
class EventResource extends JsonResource
{
    public function __construct(
        Event $resource,
        private readonly CarbonImmutable $now,
        private readonly ?User $viewer = null,
        private readonly bool $includeDetails = false,
        private readonly bool $registeredOnly = false,
    ) {
        parent::__construct($resource);
    }

    /**
     * Trả cấu trúc riêng cho thẻ Khám phá, danh sách cá nhân và trang chi tiết.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $clock = app(BusinessClock::class);
        $state = app(EventState::class);

        // Thẻ Khám phá dùng buổi đại diện đã chọn trong SQL.
        if ($this->viewer === null) {
            $status = $state->statusFromSummary($this->resource, (bool) $this->has_open, $this->first_unfinished_date !== null);

            return [
                ...$this->summary($clock, $status),
                'representative_schedule' => [
                    'id' => (int) $this->display_schedule_id,
                    'date' => $clock->formatDate($this->display_date),
                    'start_time' => $this->display_start_time,
                    'end_time' => $this->display_end_time,
                    'location' => $this->display_location,
                ],
            ];
        }

        $statuses = $this->schedules->mapWithKeys(fn (Schedule $schedule) => [
            $schedule->id => $state->scheduleStatus($schedule, $this->now, (int) $schedule->registered_count),
        ]);
        $status = $state->eventStatus($this->resource, $statuses);
        $schedules = $this->schedules;
        if ($this->registeredOnly) {
            // Trạng thái sự kiện đã tính từ toàn bộ lịch. Chỉ lọc lịch khi dựng phản hồi cá nhân.
            $schedules = $schedules->filter(fn (Schedule $schedule) => $schedule->registrations
                ->contains(fn (Registration $registration) => $registration->cancelled_at === null))->values();
        }

        // Tính quyền thao tác theo tài khoản đang xem và trạng thái hiện tại.
        $isOwner = $this->creator_id === $this->viewer->getKey();
        $cancelled = $status === EventStatus::Cancelled;
        $viewerMayJoin = ! $isOwner && ! $cancelled;

        $payload = [
            ...$this->summary($clock, $status),
            'schedules' => $schedules->map(fn (Schedule $schedule) => ScheduleResource::make(
                $schedule,
                $statuses[$schedule->id],
                $viewerMayJoin,
                $cancelled,
            )->resolve($request))->all(),
        ];

        if ($this->registeredOnly) {
            return $payload;
        }

        $canEdit = $isOwner && $state->canEdit($this->resource, $statuses);
        $payload += [
            'can_edit' => $canEdit,
            'can_cancel_event' => $canEdit,
            'can_delete' => $isOwner && $cancelled && ! $this->schedules->contains(fn (Schedule $schedule) => $schedule->registered_count > 0),
        ];

        // Trang chi tiết trả thêm thông tin người tạo và phiên bản dùng khi mở form sửa.
        if ($this->includeDetails) {
            $payload += [
                'description' => $this->description,
                'creator' => Arr::only(UserResource::make($this->creator)->resolve($request), ['id', 'full_name', 'email', 'avatar_url']),
                'version' => $this->version,
                'updated_at' => $clock->formatTimestamp($this->updated_at),
            ];
        }

        return $payload;
    }

    private function summary(BusinessClock $clock, EventStatus $status): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'image_url' => $this->image_url === null
                ? null
                : url(Storage::disk(config('filesystems.image_disk'))->url($this->image_url)),
            'status' => $status->value,
            'created_at' => $clock->formatTimestamp($this->created_at),
            'cancelled_at' => $clock->formatTimestamp($this->cancelled_at),
        ];
    }
}

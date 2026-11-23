<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Http\Resources\V1\EventResource;
use App\Http\Responses\ApiResponse;
use App\Models\Event;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\EventState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;

final class EventReadService
{
    public function __construct(
        private readonly BusinessClock $clock,
        private readonly EventState $state,
    ) {}

    public function discover(array $filters): LengthAwarePaginator
    {
        // Dùng cùng một mốc giờ để lọc bằng SQL và tính trạng thái trả về.
        $now = $this->clock->now();
        $status = isset($filters['status']) ? EventStatus::from($filters['status']) : null;

        // Thẻ Khám phá hiển thị một buổi đại diện, chọn từ toàn bộ lịch của sự kiện.
        $representativeDate = match ($status) {
            EventStatus::Cancelled => 'schedule_summary.first_date',
            EventStatus::Finished => 'schedule_summary.last_date',
            default => 'schedule_summary.first_unfinished_date',
        };

        $events = Event::query()
            ->joinSub($this->state->discoveryScheduleSummary($now), 'schedule_summary', 'schedule_summary.event_id', '=', 'events.id')
            ->join('schedules as display_schedule', function (JoinClause $join) use ($representativeDate): void {
                $join->on('display_schedule.event_id', '=', 'events.id')
                    ->on('display_schedule.date', '=', $representativeDate);
            })
            ->select([
                'events.*',
                'schedule_summary.has_open',
                'schedule_summary.first_unfinished_date',
                'display_schedule.id as display_schedule_id',
                'display_schedule.date as display_date',
                'display_schedule.start_time as display_start_time',
                'display_schedule.end_time as display_end_time',
                'display_schedule.location as display_location',
            ]);

        $this->state->filterDiscovery($events, $status);
        $this->filterDiscovery($events, $filters);

        // Dùng ID làm tiêu chí cuối để thứ tự ổn định khi các sự kiện trùng mốc giờ.
        match ($status) {
            EventStatus::Cancelled => $events->orderByDesc('events.cancelled_at')->orderByDesc('events.id'),
            EventStatus::Finished => $events->orderByDesc('display_schedule.date')->orderByDesc('display_schedule.end_time')->orderByDesc('events.id'),
            default => $events->orderBy('display_schedule.date')->orderBy('display_schedule.start_time')->orderBy('events.id'),
        };

        return $events->paginate(ApiResponse::PER_PAGE, page: $filters['page'] ?? 1)
            ->through(fn (Event $event): array => EventResource::make($event, $now)->resolve());
    }

    public function owned(User $viewer, int $page): LengthAwarePaginator
    {
        $now = $this->clock->now();
        $events = Event::query()
            ->where('creator_id', $viewer->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $this->withViewerSchedules($events, $viewer)->paginate(ApiResponse::PER_PAGE, page: $page)
            ->through(fn (Event $event): array => EventResource::make($event, $now, $viewer)->resolve());
    }

    public function detail(User $viewer, int|string $eventId): array
    {
        $now = $this->clock->now();
        $events = Event::query()->with('creator:id,full_name,email,avatar_url,role,address');
        $event = $this->withViewerSchedules($events, $viewer)->findOrFail($eventId);

        return EventResource::make($event, $now, $viewer, includeDetails: true)->resolve();
    }

    private function withViewerSchedules(Builder $events, User $viewer): Builder
    {
        // Đếm đăng ký còn hiệu lực của cả buổi. Chỉ tải bản ghi đăng ký của người xem.
        return $events->with([
            'schedules' => fn ($schedules) => $schedules->orderBy('date')
                ->withCount(['registrations as registered_count' => fn (Builder $registrations) => $registrations->active()])
                ->with(['registrations' => fn ($registrations) => $registrations->where('user_id', $viewer->getKey())]),
        ]);
    }

    private function filterDiscovery(Builder $events, array $filters): void
    {
        if (isset($filters['q']) && $filters['q'] !== '') {
            // Dùng ! để tìm %, _ và dấu gạch chéo ngược theo nghĩa đen trong LIKE.
            $pattern = '%'.strtr($filters['q'], ['!' => '!!', '%' => '!%', '_' => '!_', '\\' => '!\\']).'%';

            $events->where(fn (Builder $search) => $search
                ->whereRaw("events.title LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("events.description LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('schedules', fn (Builder $schedules) => $schedules->whereRaw("schedules.location LIKE ? ESCAPE '!'", [$pattern])));
        }

        if (isset($filters['start_date']) || isset($filters['end_date'])) {
            // Khoảng ngày và từ khóa có thể khớp ở hai buổi khác nhau của cùng sự kiện.
            $events->whereHas('schedules', function (Builder $schedules) use ($filters): void {
                if (isset($filters['start_date'])) {
                    $schedules->where('date', '>=', $filters['start_date']);
                }

                if (isset($filters['end_date'])) {
                    $schedules->where('date', '<=', $filters['end_date']);
                }
            });
        }
    }
}

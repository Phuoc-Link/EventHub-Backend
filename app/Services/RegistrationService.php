<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RegistrationService
{
    public function __construct(
        private readonly BusinessClock $clock,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @return array{registration: Registration, created: bool}
     */
    public function register(User $actor, int|string $scheduleId): array
    {
        return $this->withLockedSchedule($scheduleId, function (Event $event, Schedule $schedule, CarbonImmutable $now) use ($actor): array {
            abort_if($event->creator_id === $actor->getKey(), 403);

            $registration = $schedule->registrations()->where('user_id', $actor->getKey())->first();
            // Yêu cầu gửi lại vẫn trả đăng ký còn hiệu lực, kể cả khi buổi đã đầy, đã bắt đầu hoặc sự kiện đã hủy.
            if ($registration !== null && $registration->cancelled_at === null) {
                return ['registration' => $registration, 'created' => false];
            }

            if ($event->cancelled_at !== null) {
                throw new HttpResponseException(ApiResponse::error('EVENT_CANCELLED', 'Sự kiện đã hủy và không nhận đăng ký mới.', 409));
            }

            $this->ensureNotStarted($schedule, $now);

            // Sau khi khóa buổi, hai yêu cầu tranh chỗ không thể cùng vượt qua phép đếm này.
            if ($schedule->registrations()->active()->count() >= $schedule->capacity) {
                throw new HttpResponseException(ApiResponse::error('SCHEDULE_FULL', 'Buổi này đã đủ số người đăng ký.', 409));
            }

            // Đăng ký lại dùng bản ghi cũ để giữ ID và cập nhật mốc đăng ký.
            $created = $registration === null;
            $registration ??= $schedule->registrations()->make(['user_id' => $actor->getKey()]);
            $this->save($registration, ['registered_at' => $now->utc(), 'cancelled_at' => null]);
            $this->notifications->scheduleRegistered($event, $schedule, $actor, $now);

            return ['registration' => $registration, 'created' => $created];
        });
    }

    public function cancel(User $actor, int|string $scheduleId): Registration
    {
        return $this->withLockedSchedule($scheduleId, function (Event $event, Schedule $schedule, CarbonImmutable $now) use ($actor): Registration {
            $registration = $schedule->registrations()->where('user_id', $actor->getKey())->firstOrFail();

            // Gửi lại yêu cầu hủy trả đúng mốc đã lưu, kể cả khi giờ bắt đầu đã qua.
            if ($registration->cancelled_at !== null) {
                return $registration;
            }

            // Sau khi chủ hủy sự kiện, người dùng vẫn được hủy đăng ký của mình ở các buổi đã bắt đầu.
            if ($event->cancelled_at === null) {
                $this->ensureNotStarted($schedule, $now);
            }

            $this->save($registration, ['cancelled_at' => $now->utc()]);

            return $registration;
        });
    }

    /**
     * @template TResult
     *
     * @param  Closure(Event, Schedule, CarbonImmutable): TResult  $operation
     * @return TResult
     */
    private function withLockedSchedule(int|string $scheduleId, Closure $operation): mixed
    {
        // Tra trước để biết cần khóa sự kiện nào. Dữ liệu buổi được đọc lại sau khi có khóa sự kiện.
        $eventId = Schedule::query()->whereKey($scheduleId)->value('event_id');
        abort_if($eventId === null, 404);

        return DB::transaction(function () use ($scheduleId, $operation, $eventId): mixed {
            $event = Event::query()->lockForUpdate()->findOrFail($eventId);
            $schedule = $event->schedules()->lockForUpdate()->findOrFail($scheduleId);

            // Mỗi lần thử giao dịch lấy giờ mới, kể cả sau khi phải chờ khóa.
            return $operation($event, $schedule, $this->clock->now());
        }, 3);
    }

    private function ensureNotStarted(Schedule $schedule, CarbonImmutable $now): void
    {
        if ($now >= $this->clock->scheduleDateTime($schedule->date, $schedule->start_time)) {
            throw new HttpResponseException(ApiResponse::error('SCHEDULE_ALREADY_STARTED', 'Buổi này đã bắt đầu.', 409));
        }
    }

    private function save(Registration $registration, array $fields): void
    {
        if (! $registration->fill($fields)->save()) {
            throw new RuntimeException('Không thể lưu đăng ký.');
        }
    }
}

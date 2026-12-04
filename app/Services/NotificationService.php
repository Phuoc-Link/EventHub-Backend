<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Registration;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RuntimeException;

class NotificationService
{
    public function __construct(private readonly BusinessClock $clock) {}

    public function scheduleRegistered(Event $event, Schedule $schedule, User $actor, CarbonImmutable $now): void
    {
        $date = $this->clock->formatDate($schedule->date);
        $this->save(
            collect([$event->creator_id]),
            $schedule->getKey(),
            NotificationType::ScheduleRegistered,
            "{$actor->full_name} vừa đăng ký buổi ngày {$date} của sự kiện “{$event->title}”.",
            $now,
        );
    }

    public function eventCancelled(Event $event, Collection $scheduleIds, CarbonImmutable $now): void
    {
        // Mỗi người chỉ nhận một thông báo hủy, kể cả khi đăng ký nhiều buổi.
        $recipients = Registration::query()->active()
            ->whereIn('schedule_id', $scheduleIds)
            ->distinct()->orderBy('user_id')->pluck('user_id');

        $this->save(
            $recipients,
            null,
            NotificationType::EventCancelled,
            "Sự kiện “{$event->title}” đã bị hủy.",
            $now,
        );
    }

    public function scheduleUpdated(Event $event, Schedule $schedule, array $before, CarbonImmutable $now): void
    {
        $oldDate = $this->clock->formatDate($before['date']);
        $changes = [];
        if ($before['date'] !== $schedule->date) {
            $changes[] = 'ngày tổ chức chuyển sang '.$this->clock->formatDate($schedule->date);
        }
        if ($before['start_time'] !== $schedule->start_time || $before['end_time'] !== $schedule->end_time) {
            $changes[] = "giờ tổ chức đổi từ {$before['start_time']}–{$before['end_time']} sang {$schedule->start_time}–{$schedule->end_time}";
        }
        if ($before['location'] !== $schedule->location) {
            $changes[] = "địa điểm chuyển đến {$schedule->location}";
        } elseif ($before['google_place_id'] !== $schedule->google_place_id) {
            $changes[] = 'điểm chỉ đường đã thay đổi';
        }

        if ($changes === []) {
            return;
        }

        $recipients = $schedule->registrations()->active()->orderBy('user_id')->pluck('user_id');
        $this->save(
            $recipients,
            $schedule->getKey(),
            NotificationType::ScheduleUpdated,
            "Buổi ngày {$oldDate} của sự kiện “{$event->title}” được cập nhật: ".implode(', ', $changes).'.',
            $now,
        );
    }

    private function save(Collection $recipientIds, ?int $scheduleId, NotificationType $type, string $message, CarbonImmutable $now): void
    {
        $createdAt = $now->utc()->toDateTimeString();
        foreach ($recipientIds->chunk(500) as $recipients) {
            // Tách lô để mỗi lệnh ghi vừa giới hạn tham số của MySQL.
            $rows = $recipients->map(static fn (int $recipientId) => [
                'recipient_id' => $recipientId,
                'schedule_id' => $scheduleId,
                'type' => $type->value,
                'message' => $message,
                'created_at' => $createdAt,
            ])->values()->all();
            if (! Notification::query()->insert($rows)) {
                throw new RuntimeException('Không thể lưu thông báo.');
            }
        }
    }
}

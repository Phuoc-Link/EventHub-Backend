<?php

namespace App\Support;

use App\Enums\EventStatus;
use App\Enums\ScheduleStatus;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EventState
{
    public function __construct(private readonly BusinessClock $clock) {}

    public function scheduleStatus(Schedule $schedule, CarbonImmutable $now, int $registeredCount): ScheduleStatus
    {
        $start = $this->clock->scheduleDateTime($schedule->date, $schedule->start_time);
        $end = $this->clock->scheduleDateTime($schedule->date, $schedule->end_time);

        return match (true) {
            $now >= $end => ScheduleStatus::Finished,
            $now >= $start => ScheduleStatus::InProgress,
            $registeredCount >= $schedule->capacity => ScheduleStatus::ClosedForRegistration,
            default => ScheduleStatus::OpenForRegistration,
        };
    }

    public function eventStatus(Event $event, iterable $scheduleStatuses): EventStatus
    {
        $hasUnfinished = false;

        foreach ($scheduleStatuses as $status) {
            if ($status === ScheduleStatus::OpenForRegistration) {
                return $this->statusFromSummary($event, true, true);
            }

            $hasUnfinished = $hasUnfinished || $status !== ScheduleStatus::Finished;
        }

        return $this->statusFromSummary($event, false, $hasUnfinished);
    }

    public function statusFromSummary(Event $event, bool $hasOpen, bool $hasUnfinished): EventStatus
    {
        return match (true) {
            $event->cancelled_at !== null => EventStatus::Cancelled,
            $hasOpen => EventStatus::OpenForRegistration,
            ! $hasUnfinished => EventStatus::Finished,
            default => EventStatus::ClosedForRegistration,
        };
    }

    public function isScheduleEditable(ScheduleStatus $status): bool
    {
        return $status === ScheduleStatus::OpenForRegistration || $status === ScheduleStatus::ClosedForRegistration;
    }

    public function canEdit(Event $event, iterable $scheduleStatuses): bool
    {
        if ($event->cancelled_at !== null) {
            return false;
        }

        foreach ($scheduleStatuses as $status) {
            if ($this->isScheduleEditable($status)) {
                return true;
            }
        }

        return false;
    }

    public function discoveryScheduleSummary(CarbonImmutable $now): Builder
    {
        $activeRegistrations = Registration::query()
            ->active()
            ->select('schedule_id')
            ->selectRaw('COUNT(*) AS registered_count')
            ->groupBy('schedule_id');

        $localNow = $now->format('Y-m-d H:i:s');
        $endsAfterNow = 'TIMESTAMP(schedules.date, schedules.end_time) > ?';
        $startsAfterNow = 'TIMESTAMP(schedules.date, schedules.start_time) > ?';

        return Schedule::query()
            ->leftJoinSub($activeRegistrations, 'active_registrations', 'active_registrations.schedule_id', '=', 'schedules.id')
            ->select('schedules.event_id')
            ->selectRaw('MIN(schedules.date) AS first_date')
            ->selectRaw('MAX(schedules.date) AS last_date')
            ->selectRaw("MIN(CASE WHEN $endsAfterNow THEN schedules.date END) AS first_unfinished_date", [$localNow])
            ->selectRaw(
                "MAX(CASE WHEN $endsAfterNow AND $startsAfterNow
                    AND COALESCE(active_registrations.registered_count, 0) < schedules.capacity
                    THEN 1 ELSE 0 END) AS has_open",
                [$localNow, $localNow],
            )
            ->groupBy('schedules.event_id');
    }

    public function filterDiscovery(Builder $query, ?EventStatus $status): void
    {
        if ($status === EventStatus::Cancelled) {
            $query->whereNotNull('events.cancelled_at');

            return;
        }

        $query->whereNull('events.cancelled_at');

        if ($status === EventStatus::Finished) {
            $query->whereNull('schedule_summary.first_unfinished_date');

            return;
        }

        $query->whereNotNull('schedule_summary.first_unfinished_date');

        if ($status !== null) {
            $query->where('schedule_summary.has_open', (int) ($status === EventStatus::OpenForRegistration));
        }
    }
}

<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use App\Support\BusinessClock;
use App\Support\EventState;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ScheduleService
{
    private const FIELDS = ['date', 'start_time', 'end_time', 'location', 'capacity'];

    public function __construct(private readonly BusinessClock $clock, private readonly EventState $state) {}

    public function registeredCounts(Collection $schedules): Collection
    {
        return Registration::query()
            ->whereIn('schedule_id', $schedules->keys())
            ->whereNull('cancelled_at')
            ->selectRaw('schedule_id, count(*) as total')
            ->groupBy('schedule_id')
            ->pluck('total', 'schedule_id');
    }

    public function validateDates(array $submitted, CarbonImmutable $now, array $lockedIds = []): void
    {
        $seen = [];
        $errors = [];
        foreach ($submitted as $index => $entry) {
            $date = $entry['date'];
            if (isset($seen[$date])) {
                $errors["schedules.$index.date"] = 'Mỗi ngày chỉ được có một buổi.';
            }
            $seen[$date] = true;

            if (! in_array($entry['id'] ?? null, $lockedIds, true)
                && $this->clock->scheduleDateTime($date, $entry['start_time'])->lessThanOrEqualTo($now)) {
                $errors["schedules.$index.start_time"] = 'Giờ bắt đầu phải sau thời điểm hiện tại.';
            }
            if ($entry['end_time'] <= $entry['start_time']) {
                $errors["schedules.$index.end_time"] = 'Giờ kết thúc phải sau giờ bắt đầu.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function add(Event $event, array $submitted): void
    {
        foreach ($submitted as $entry) {
            $schedule = new Schedule;
            $schedule->event_id = $event->getKey();
            $this->save($schedule, Arr::only($entry, self::FIELDS));
        }
    }

    public function replace(
        Event $event,
        Collection $existing,
        array $submitted,
        Collection $statuses,
        Collection $registeredCounts,
        CarbonImmutable $now,
    ): void {
        $byId = $this->indexSubmitted($existing, $submitted);
        $lockedIds = $statuses->reject($this->state->isScheduleEditable(...))->keys()->all();
        foreach ($lockedIds as $id) {
            $entry = $byId[$id] ?? null;
            $before = $existing[$id]->only(self::FIELDS);
            if ($entry === null || $before !== array_replace($before, Arr::only($entry, self::FIELDS))) {
                throw new HttpResponseException(ApiResponse::error('SCHEDULE_NOT_EDITABLE', 'Không thể thay đổi hoặc xóa buổi đã bắt đầu.', 409));
            }
        }

        $this->validateDates($submitted, $now, $lockedIds);
        foreach ($byId as $id => $entry) {
            if ($entry['capacity'] < (int) $registeredCounts->get($id, 0)) {
                throw new HttpResponseException(ApiResponse::error('CAPACITY_BELOW_ACTIVE_REGISTRATIONS', 'Sức chứa không thể thấp hơn số đăng ký còn hiệu lực.', 409));
            }
        }

        $removed = array_values(array_diff($existing->keys()->all(), array_keys($byId)));
        foreach ($removed as $id) {
            if ((int) $registeredCounts->get($id, 0) > 0) {
                throw new HttpResponseException(ApiResponse::error('SCHEDULE_HAS_ACTIVE_REGISTRATIONS', 'Không thể xóa buổi còn người đăng ký.', 409));
            }
        }

        if ($removed !== []) {
            Registration::query()->whereIn('schedule_id', $removed)->whereNotNull('cancelled_at')->delete();
            $event->schedules()->whereKey($removed)->delete();
        }

        $this->moveChangedDatesAside($existing, $submitted, $byId);

        foreach ($byId as $id => $entry) {
            if (! in_array($id, $lockedIds, true)) {
                $this->save($existing[$id], Arr::only($entry, self::FIELDS));
            }
        }
        $this->add($event, array_filter($submitted, fn (array $entry): bool => ! isset($entry['id'])));
    }

    private function indexSubmitted(Collection $existing, array $submitted): array
    {
        $byId = [];
        $errors = [];
        foreach ($submitted as $index => $entry) {
            $id = $entry['id'] ?? null;
            if ($id === null) {
                continue;
            }

            if (! $existing->has($id)) {
                $errors["schedules.$index.id"] = 'Buổi này không thuộc sự kiện.';
            } elseif (isset($byId[$id])) {
                $errors["schedules.$index.id"] = 'Buổi này đã được gửi nhiều hơn một lần.';
            } else {
                $byId[$id] = $entry;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $byId;
    }

    private function moveChangedDatesAside(Collection $existing, array $submitted, array $byId): void
    {
        $occupied = array_fill_keys(array_merge($existing->pluck('date')->all(), array_column($submitted, 'date')), true);
        $temporary = CarbonImmutable::create(1000, 1, 1, 0, 0, 0, 'UTC');
        foreach ($byId as $id => $entry) {
            $schedule = $existing[$id];
            if ($schedule->date === $entry['date']) {
                continue;
            }

            // Free all moving dates before assigning any final dates.
            while (isset($occupied[$temporary->toDateString()])) {
                $temporary = $temporary->addDay();
            }
            $this->save($schedule, ['date' => $temporary->toDateString()]);
            $temporary = $temporary->addDay();
        }
    }

    private function save(Schedule $schedule, array $fields): void
    {
        if (! $schedule->forceFill($fields)->save()) {
            throw new RuntimeException('Không thể lưu buổi.');
        }
    }
}

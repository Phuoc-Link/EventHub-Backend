<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\EventState;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EventService
{
    public function __construct(
        private readonly BusinessClock $clock,
        private readonly EventState $state,
        private readonly ScheduleService $schedules,
    ) {}

    public function create(User $actor, array $data): Event
    {
        Gate::forUser($actor)->authorize('create', Event::class);

        return $this->withCoverImage($data['image'] ?? null, function (?string $imagePath) use ($actor, $data): Event {
            return DB::transaction(function () use ($actor, $data, $imagePath): Event {
                $this->schedules->validateDates($data['schedules'], $this->clock->now());

                $event = new Event;
                $event->forceFill([
                    'creator_id' => $actor->getKey(),
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'image_url' => $imagePath,
                    'version' => 1,
                ]);
                $this->save($event);
                $this->schedules->add($event, $data['schedules']);

                return $event;
            }, 3);
        });
    }

    public function update(User $actor, int|string $eventId, array $data): Event
    {
        $image = $data['image'] ?? null;
        if ($image !== null) {
            // Reject an unauthorized upload before writing to the public disk.
            Gate::forUser($actor)->authorize('update', Event::query()->findOrFail($eventId));
        }

        return $this->withCoverImage($image, function (?string $imagePath) use ($actor, $eventId, $data): Event {
            return DB::transaction(function () use ($actor, $eventId, $data, $imagePath): Event {
                $event = Event::query()->lockForUpdate()->findOrFail($eventId);
                Gate::forUser($actor)->authorize('update', $event);
                $existing = $event->schedules()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $now = $this->clock->now();

                if ($event->version !== $data['version']) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_VERSION_CONFLICT', 'Sự kiện đã thay đổi. Vui lòng tải lại trước khi cập nhật.', 409));
                }

                if ($event->cancelled_at !== null) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_CANCELLED', 'Sự kiện đã hủy và không thể cập nhật.', 409));
                }

                $registeredCounts = $this->schedules->registeredCounts($existing);
                $statuses = $existing->map(fn (Schedule $schedule) => $this->state->scheduleStatus(
                    $schedule,
                    $now,
                    (int) $registeredCounts->get($schedule->getKey(), 0),
                ));
                if (! $this->state->canEdit($event, $statuses)) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_LOCKED', 'Sự kiện không còn buổi nào để cập nhật.', 409));
                }

                if (isset($data['schedules'])) {
                    $this->schedules->replace($event, $existing, $data['schedules'], $statuses, $registeredCounts, $now);
                }

                $oldImage = $event->image_url;
                $event->forceFill(Arr::only($data, ['title', 'description']));
                if ($imagePath !== null || ($data['remove_image'] ?? false)) {
                    $event->image_url = $imagePath;
                }
                $event->version++;
                $this->save($event);

                if (is_string($oldImage) && $oldImage !== $event->image_url
                    && preg_match('~\Aevents/[a-z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $oldImage)) {
                    DB::afterCommit(fn () => $this->deleteCover($this->coverDisk(), $oldImage, checkReferences: true));
                }

                return $event;
            }, 3);
        });
    }

    private function save(Event $event): void
    {
        if (! $event->save()) {
            throw new RuntimeException('Không thể lưu sự kiện.');
        }
    }

    private function withCoverImage(?UploadedFile $image, Closure $operation): Event
    {
        if ($image === null) {
            return $operation(null);
        }

        $disk = $this->coverDisk();
        $filename = $image->hashName();
        $imagePath = 'events/'.$filename;

        try {
            if ($disk->putFileAs('events', $image, $filename, 'public') === false) {
                throw new RuntimeException('Không thể lưu ảnh bìa sự kiện.');
            }

            return $operation($imagePath);
        } catch (Throwable $exception) {
            $this->deleteCover($disk, $imagePath);

            throw $exception;
        }
    }

    private function coverDisk(): Filesystem
    {
        return Storage::disk(config('filesystems.image_disk', 'public'));
    }

    private function deleteCover(Filesystem $disk, string $path, bool $checkReferences = false): void
    {
        try {
            if ($checkReferences && Event::query()->where('image_url', $path)->exists()) {
                return;
            }

            if (! $disk->delete($path)) {
                Log::warning('Không thể xóa ảnh bìa sự kiện.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('Không thể xóa ảnh bìa sự kiện.', ['path' => $path, 'exception' => $exception]);
        }
    }
}

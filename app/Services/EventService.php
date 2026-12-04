<?php

namespace App\Services;

use App\Http\Responses\ApiResponse;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use App\Support\EventState;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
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
        private readonly NotificationService $notifications,
    ) {}

    public function create(User $actor, array $data): Event
    {
        Gate::forUser($actor)->authorize('create', Event::class);

        return $this->withCoverImage($data['image'] ?? null, function (?string $imagePath) use ($actor, $data): Event {
            // Lưu sự kiện và lịch trong cùng một giao dịch để tránh tạo sự kiện thiếu buổi.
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
            // Kiểm tra quyền trước khi ghi ảnh mới vào vùng lưu trữ công khai.
            Gate::forUser($actor)->authorize('update', Event::query()->findOrFail($eventId));
        }

        return $this->withCoverImage($image, function (?string $imagePath) use ($actor, $eventId, $data): Event {
            return DB::transaction(function () use ($actor, $eventId, $data, $imagePath): Event {
                // Khóa sự kiện trước, rồi khóa các buổi theo ID để tránh hai yêu cầu giữ khóa rồi chờ nhau.
                $event = Event::query()->lockForUpdate()->findOrFail($eventId);
                Gate::forUser($actor)->authorize('update', $event);
                $existing = $this->lockSchedules($event);

                // Lấy mốc giờ sau khi có đủ khóa để tính đúng trạng thái nếu yêu cầu phải chờ.
                $now = $this->clock->now();

                // Báo lỗi phiên bản cho biểu mẫu cũ trước khi đối chiếu với lịch hiện tại.
                if ($event->version !== $data['version']) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_VERSION_CONFLICT', 'Sự kiện đã thay đổi. Vui lòng tải lại trước khi cập nhật.', 409));
                }

                if ($event->cancelled_at !== null) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_CANCELLED', 'Sự kiện đã hủy và không thể cập nhật.', 409));
                }

                // Kiểm tra còn buổi sửa được dựa trên mốc giờ chung và số đăng ký còn hiệu lực.
                $registeredCounts = $this->schedules->registeredCounts($existing);
                $statuses = $this->scheduleStatuses($existing, $registeredCounts, $now);
                if (! $this->state->canEdit($event, $statuses)) {
                    throw new HttpResponseException(ApiResponse::error('EVENT_LOCKED', 'Sự kiện không còn buổi nào để cập nhật.', 409));
                }

                $oldImage = $event->image_url;
                $event->forceFill(Arr::only($data, ['title', 'description']));
                if ($imagePath !== null || ($data['remove_image'] ?? false)) {
                    $event->image_url = $imagePath;
                }

                // Khi có schedules, danh sách gửi lên là toàn bộ lịch mới. Bỏ trường này thì giữ lịch cũ.
                if (isset($data['schedules'])) {
                    $this->schedules->replace($event, $existing, $data['schedules'], $statuses, $registeredCounts, $now);
                }

                // Mỗi lần cập nhật thành công tăng phiên bản đúng một lần, kể cả khi chỉ thay ảnh.
                $event->version++;
                $this->save($event);

                // Dọn ảnh bìa cũ sau khi CSDL đã xác nhận lưu thành công.
                if ($oldImage !== $event->image_url) {
                    $this->deleteCoverAfterCommit($oldImage);
                }

                return $event;
            }, 3);
        });
    }

    public function cancel(User $actor, int|string $eventId): CarbonImmutable
    {
        return DB::transaction(function () use ($actor, $eventId): CarbonImmutable {
            $event = Event::query()->lockForUpdate()->findOrFail($eventId);
            Gate::forUser($actor)->authorize('update', $event);
            $schedules = $this->lockSchedules($event);
            $now = $this->clock->now();

            // Hủy lại giữ thời điểm hủy và phiên bản, kể cả sau giờ tổ chức cũ.
            if ($event->cancelled_at !== null) {
                return $now;
            }

            $statuses = $this->scheduleStatuses($schedules, $this->schedules->registeredCounts($schedules), $now);
            if (! $this->state->canEdit($event, $statuses)) {
                throw new HttpResponseException(ApiResponse::error('EVENT_LOCKED', 'Sự kiện không còn buổi nào để hủy.', 409));
            }

            // Chỉ đổi trạng thái sự kiện. Mỗi người tự hủy đăng ký của mình.
            $event->cancelled_at = $now->utc();
            $event->version++;
            $this->save($event);
            $this->notifications->eventCancelled($event, $schedules->keys(), $now);

            return $now;
        }, 3);
    }

    public function delete(User $actor, int|string $eventId): void
    {
        DB::transaction(function () use ($actor, $eventId): void {
            $event = Event::query()->lockForUpdate()->findOrFail($eventId);
            Gate::forUser($actor)->authorize('delete', $event);
            $schedules = $this->lockSchedules($event);

            if ($event->cancelled_at === null) {
                throw new HttpResponseException(ApiResponse::error('EVENT_NOT_CANCELLED', 'Hãy hủy sự kiện trước khi xóa.', 409));
            }

            if ($this->schedules->registeredCounts($schedules)->isNotEmpty()) {
                throw new HttpResponseException(ApiResponse::error('EVENT_HAS_ACTIVE_REGISTRATIONS', 'Không thể xóa sự kiện còn đăng ký có hiệu lực.', 409));
            }

            // Khóa ngoại yêu cầu xóa đăng ký đã hủy trước, rồi đến các buổi và sự kiện.
            Registration::query()->whereIn('schedule_id', $schedules->keys())->whereNotNull('cancelled_at')->delete();
            $event->schedules()->delete();
            if (! $event->delete()) {
                throw new RuntimeException('Không thể xóa sự kiện.');
            }

            $this->deleteCoverAfterCommit($event->image_url);
        }, 3);
    }

    private function lockSchedules(Event $event): Collection
    {
        return $event->schedules()->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    private function scheduleStatuses(Collection $schedules, Collection $registeredCounts, CarbonImmutable $now): Collection
    {
        return $schedules->map(fn (Schedule $schedule) => $this->state->scheduleStatus(
            $schedule,
            $now,
            (int) $registeredCounts->get($schedule->getKey(), 0),
        ));
    }

    private function deleteCoverAfterCommit(?string $path): void
    {
        // Chỉ lên lịch xóa ảnh do ứng dụng quản lý và chờ CSDL xác nhận giao dịch.
        if ($path !== null && preg_match('~\Aevents/[a-z0-9_-]+\.(?:jpe?g|png|webp)\z~i', $path)) {
            DB::afterCommit(fn () => $this->deleteCover($path, checkReferences: true));
        }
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
            // Mỗi yêu cầu lưu ảnh mới một lần. CSDL có thể thử lại giao dịch với cùng file.
            if ($disk->putFileAs('events', $image, $filename, 'public') === false) {
                throw new RuntimeException('Không thể lưu ảnh bìa sự kiện.');
            }

            return $operation($imagePath);
        } catch (Throwable $exception) {
            // Nếu thao tác thất bại, dọn file vừa tạo rồi trả lại lỗi ban đầu.
            $this->deleteCover($imagePath, $disk);

            throw $exception;
        }
    }

    private function coverDisk(): Filesystem
    {
        return Storage::disk(config('filesystems.image_disk', 'public'));
    }

    private function deleteCover(string $path, ?Filesystem $disk = null, bool $checkReferences = false): void
    {
        try {
            // Giữ file khi còn bất kỳ sự kiện nào dùng chung đường dẫn này.
            if ($checkReferences && Event::query()->where('image_url', $path)->exists()) {
                return;
            }

            if (! ($disk ?? $this->coverDisk())->delete($path)) {
                Log::warning('Không thể xóa ảnh bìa sự kiện.', ['path' => $path]);
            }
        } catch (Throwable $exception) {
            Log::warning('Không thể xóa ảnh bìa sự kiện.', ['path' => $path, 'exception' => $exception]);
        }
    }
}

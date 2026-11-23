<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoSeeder extends Seeder
{
    private const OWNER_AVATAR = 'avatars/eventhub-demo-owner.jpg';

    private const WORKSHOP_COVER = 'events/eventhub-demo-workshop.jpg';

    private const COMMUNITY_COVER = 'events/eventhub-demo-community.jpg';

    public function run(BusinessClock $clock): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Chỉ tạo dữ liệu demo ở môi trường local hoặc testing.');
        }

        $this->copyImages();
        $now = $clock->now()->startOfSecond();

        DB::transaction(function () use ($now): void {
            $owner = $this->account('owner@eventhub.test', 'Chủ sự kiện mẫu', self::OWNER_AVATAR);
            $firstGuest = $this->account('user1@eventhub.test', 'Người tham gia mẫu 1');
            $secondGuest = $this->account('user2@eventhub.test', 'Người tham gia mẫu 2');
            $this->seedEvents($owner, $firstGuest, $secondGuest, $now);
        }, 3);
    }

    private function copyImages(): void
    {
        $disk = Storage::disk(config('filesystems.image_disk', 'public'));
        foreach ([self::OWNER_AVATAR, self::WORKSHOP_COVER, self::COMMUNITY_COVER] as $path) {
            // Ảnh mẫu nằm trong mã nguồn, tách khỏi file người dùng tải lên.
            if (! $disk->exists($path) && ! $disk->put($path, File::get(__DIR__.'/images/'.basename($path)), 'public')) {
                throw new RuntimeException("Không thể lưu ảnh mẫu $path.");
            }
        }
    }

    private function account(string $email, string $fullName, ?string $avatar = null): User
    {
        // Giữ hồ sơ và mật khẩu nếu tài khoản mẫu đã tồn tại.
        return User::query()->firstOrCreate(
            ['email' => $email],
            ['full_name' => $fullName, 'password' => 'password123', 'avatar_url' => $avatar],
        );
    }

    private function seedEvents(User $owner, User $firstGuest, User $secondGuest, CarbonImmutable $now): void
    {
        $createdAt = $now->subWeek()->utc();
        $registeredAt = $now->subDays(2)->utc();
        $cancelledAt = $now->subHour()->utc();
        $yesterday = $now->subDay();
        $tomorrow = $now->addDay();
        $dayAfterTomorrow = $now->addDays(2);

        $this->event($owner, [
            'title' => 'Hội thảo Công nghệ EventHub',
            'description' => 'Hai buổi thực hành giúp sinh viên làm quen với thiết kế và sử dụng API.',
            'image_url' => self::WORKSHOP_COVER,
            'created_at' => $createdAt,
        ], [
            $this->schedule($tomorrow->setTime(9, 0), 'Hội trường A', 5),
            $this->schedule($dayAfterTomorrow->setTime(14, 0), 'Phòng thực hành B', 8),
        ]);

        $full = $this->event($owner, [
            'title' => 'Thực hành Thiết kế API',
            'description' => 'Buổi hướng dẫn với một chỗ đã được đăng ký.',
            'created_at' => $createdAt,
        ], [
            $this->schedule($tomorrow->setTime(14, 0), 'Phòng thực hành B', 1),
        ]);
        $this->register($full, $secondGuest, $registeredAt);

        // Buổi trong ngày không qua nửa đêm. Sát đầu và cuối ngày, dùng giờ ở trong cùng ngày.
        $this->event($owner, [
            'title' => 'Tọa đàm Đang diễn ra',
            'description' => 'Sinh viên trao đổi về cách tổ chức và tham gia hoạt động trong trường.',
            'image_url' => self::COMMUNITY_COVER,
            'created_at' => $createdAt,
        ], [
            $this->schedule(
                $now->subMinutes(30)->max($now->startOfDay()),
                'Hội trường A',
                end: $now->addHours(2)->min($now->setTime(23, 59, 59)),
            ),
        ]);

        $finished = $this->event($owner, [
            'title' => 'Gặp gỡ Cộng đồng',
            'description' => 'Buổi sinh hoạt của nhóm tình nguyện đã kết thúc.',
            'image_url' => self::COMMUNITY_COVER,
            'created_at' => $createdAt,
        ], [
            $this->schedule($yesterday->setTime(15, 0), 'Sân sinh hoạt chung'),
        ]);
        $this->register($finished, $firstGuest, $registeredAt);

        $this->event($owner, [
            'title' => 'Chuỗi Chia sẻ Hai ngày',
            'description' => 'Buổi đầu đã kết thúc. Chủ còn có thể cập nhật thông tin và buổi tiếp theo.',
            'created_at' => $createdAt,
        ], [
            $this->schedule($yesterday->setTime(9, 0), 'Phòng C'),
            $this->schedule($now->addDays(3)->setTime(9, 0), 'Phòng C'),
        ]);

        $cancelledWithRegistration = $this->event($owner, [
            'title' => 'Seminar Đã hủy còn đăng ký',
            'description' => 'Người tham gia cần hủy đăng ký để chủ có thể xóa sự kiện đã hủy.',
            'created_at' => $createdAt,
            'cancelled_at' => $cancelledAt,
            'version' => 2,
        ], [
            $this->schedule($dayAfterTomorrow->setTime(10, 0), 'Phòng D'),
        ]);
        $this->register($cancelledWithRegistration, $firstGuest, $registeredAt);

        $cancelledWithoutActiveRegistration = $this->event($owner, [
            'title' => 'Buổi giao lưu Đã hủy',
            'description' => 'Sự kiện đã hủy và chủ có thể xóa ngay.',
            'image_url' => self::COMMUNITY_COVER,
            'created_at' => $createdAt,
            'cancelled_at' => $cancelledAt,
            'version' => 2,
        ], [
            $this->schedule($now->addDays(3)->setTime(14, 0), 'Sân sinh hoạt chung'),
        ]);
        $this->register($cancelledWithoutActiveRegistration, $secondGuest, $registeredAt, $now->subMinutes(30)->utc());
    }

    private function event(User $owner, array $attributes, array $schedules): ?Schedule
    {
        // Giữ dữ liệu của mẫu có cùng chủ và tiêu đề. Chỉ tạo lịch và đăng ký cho mẫu mới.
        $event = Event::query()->firstOrCreate(
            ['creator_id' => $owner->id, 'title' => $attributes['title']],
            $attributes,
        );

        return $event->wasRecentlyCreated ? $event->schedules()->createMany($schedules)->first() : null;
    }

    private function schedule(CarbonImmutable $start, string $location, int $capacity = 15, ?CarbonImmutable $end = null): array
    {
        // DATE và TIME của các buổi dùng giờ Việt Nam do BusinessClock cung cấp.
        return [
            'date' => $start->toDateString(),
            'start_time' => $start->toTimeString(),
            'end_time' => ($end ?? $start->addHours(2))->toTimeString(),
            'location' => $location,
            'capacity' => $capacity,
        ];
    }

    private function register(?Schedule $schedule, User $guest, CarbonImmutable $registeredAt, ?CarbonImmutable $cancelledAt = null): void
    {
        $schedule?->registrations()->create([
            'user_id' => $guest->id,
            'registered_at' => $registeredAt,
            'cancelled_at' => $cancelledAt,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.image_disk' => 'public']);
        Storage::fake('public', ['url' => 'http://localhost/storage']);
    }

    #[DataProvider('seedTimes')]
    public function test_fresh_demo_data_covers_the_scenarios_in_the_api(string $time): void
    {
        $this->travelTo(Carbon::parse($time, BusinessClock::TIMEZONE));
        $this->seed();

        $accounts = User::query()->orderBy('email')->get()->keyBy('email');
        $this->assertSame(['owner@eventhub.test', 'user1@eventhub.test', 'user2@eventhub.test'], $accounts->keys()->all());
        foreach ($accounts as $account) {
            $this->assertSame(UserRole::User, $account->role);
            $this->assertTrue(Hash::check('password123', $account->password));
        }
        $owner = $accounts['owner@eventhub.test'];

        Sanctum::actingAs($owner);
        $list = $this->getJson('/api/v1/me/events')->assertOk()->assertJsonPath('meta.total', 7);
        $events = collect($list->json('data'));
        $this->assertDatabaseCount('events', 7);

        // Đối chiếu trạng thái qua API như khi mở danh sách sự kiện đã tạo.
        $open = $events->sole(fn (array $event) => $event['status'] === 'mo_dang_ky'
            && count($event['schedules']) > 1
            && collect($event['schedules'])->every(fn (array $schedule) => $schedule['status'] === 'mo_dang_ky'));
        $this->assertTrue($open['can_edit']);

        $full = $events->sole(fn (array $event) => $event['status'] === 'dong_dang_ky'
            && $event['schedules'][0]['status'] === 'dong_dang_ky');
        $this->assertSame(1, $full['schedules'][0]['capacity']);
        $this->assertSame(1, $full['schedules'][0]['registered_count']);
        $this->assertSame(0, $full['schedules'][0]['remaining_slots']);

        $running = $events->sole(fn (array $event) => $event['schedules'][0]['status'] === 'dang_dien_ra');
        $this->assertSame('dong_dang_ky', $running['status']);
        $this->assertFalse($running['can_edit']);

        $finished = $events->sole('status', 'da_ket_thuc');
        $this->assertSame('da_ket_thuc', $finished['schedules'][0]['status']);
        $this->assertFalse($finished['can_edit']);

        $mixed = $events->sole(fn (array $event) => $event['status'] === 'mo_dang_ky'
            && $event['schedules'][0]['status'] === 'da_ket_thuc');
        $this->assertTrue(collect($mixed['schedules'])->contains('status', 'mo_dang_ky'));
        $this->assertTrue($mixed['can_edit']);

        $cancelled = $events->where('status', 'da_huy');
        $this->assertCount(2, $cancelled);
        $deletable = $cancelled->sole('can_delete', true);
        $blocked = $cancelled->sole('can_delete', false);
        $this->assertSame(0, array_sum(array_column($deletable['schedules'], 'registered_count')));
        $this->assertGreaterThan(0, array_sum(array_column($blocked['schedules'], 'registered_count')));

        $registrations = Registration::query()->get();
        $this->assertEqualsCanonicalizing([$accounts['user1@eventhub.test']->id, $accounts['user2@eventhub.test']->id],
            $registrations->pluck('user_id')->unique()->values()->all());
        $this->assertTrue($registrations->contains(fn (Registration $registration) => $registration->cancelled_at !== null));

        $disk = Storage::disk('public');
        $this->assertNotNull($owner->avatar_url);
        $disk->assertExists($owner->avatar_url);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.avatar_url', $disk->url($owner->avatar_url));

        $covers = Event::query()->whereNotNull('image_url')->distinct()->pluck('image_url');
        $this->assertCount(2, $covers);
        foreach ($covers as $cover) {
            $disk->assertExists($cover);
            $this->assertContains($disk->url($cover), $events->pluck('image_url')->all());
        }
    }

    public static function seedTimes(): array
    {
        return [
            'đầu ngày theo giờ Việt Nam' => ['2026-11-23 00:00:00'],
            'cuối năm theo giờ Việt Nam' => ['2026-12-31 23:59:00'],
        ];
    }

    public function test_reseeding_keeps_existing_demo_rows_and_user_edits(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 10:00:00', BusinessClock::TIMEZONE));
        $this->seed();

        // Mô phỏng tài khoản đã sửa hồ sơ và thay đổi dữ liệu sau khi chạy thử.
        $owner = User::query()->where('email', 'owner@eventhub.test')->firstOrFail();
        $owner->forceFill(['full_name' => 'Tên đã sửa', 'avatar_url' => null, 'password' => 'new-password'])->save();
        $event = Event::query()->orderBy('id')->firstOrFail();
        $event->update(['description' => 'Mô tả đã sửa', 'version' => 2]);
        $registration = Registration::query()->active()->orderBy('id')->firstOrFail();
        $registration->update(['cancelled_at' => now('UTC')]);

        $before = [];
        foreach (['users', 'events', 'schedules', 'registrations'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get();
        }

        $this->travel(1)->day();
        $this->seed();

        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get(), "Dữ liệu $table phải được giữ khi seed lại.");
        }
    }
}

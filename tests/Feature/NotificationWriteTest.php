<?php

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationWriteTest extends TestCase
{
    use RefreshDatabase;

    private const CANCEL_EVENT = ['status' => 'da_huy'];

    private const CANCEL_REGISTRATION = ['status' => 'da_huy_dang_ky'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2030-12-01 08:00:00', BusinessClock::TIMEZONE));
    }

    public function test_only_actual_registrations_notify_the_organizer(): void
    {
        [$owner, $event] = $this->event();
        $schedule = $this->schedule($event, ['capacity' => 1]);
        $participant = User::factory()->create(['full_name' => 'Nguyễn An']);
        $url = $this->registrationUrl($schedule);

        Sanctum::actingAs($participant);
        $this->postJson($url)->assertCreated();
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('notifications', 1);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson($url)->assertConflict();
        $this->assertDatabaseCount('notifications', 1);

        Sanctum::actingAs($participant);
        $this->patchJson($url, self::CANCEL_REGISTRATION)->assertOk();
        $this->assertDatabaseCount('notifications', 1);
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();

        $notifications = Notification::query()->get();
        $this->assertCount(2, $notifications);
        foreach ($notifications as $notification) {
            $this->assertSame($owner->id, $notification->recipient_id);
            $this->assertSame($schedule->id, $notification->schedule_id);
            $this->assertSame(NotificationType::ScheduleRegistered, $notification->type);
            $this->assertStringContainsString('Nguyễn An vừa đăng ký buổi ngày 03-12-2030', $notification->message);
            $this->assertSame('2030-12-01 01:00:00', $notification->created_at->toDateTimeString());
            $this->assertNull($notification->read_at);
        }
    }

    public function test_event_cancellation_notifies_each_active_participant_only_once(): void
    {
        [$owner, $event] = $this->event();
        $first = $this->schedule($event);
        $second = $this->schedule($event, ['date' => '2030-12-04']);
        $both = User::factory()->create();
        $other = User::factory()->create();
        $this->register($first, $both);
        $this->register($second, $both);
        $this->register($second, $other);
        $this->register($second, User::factory()->create(), cancelled: true);

        Sanctum::actingAs($owner);
        $url = "/api/v1/events/{$event->id}";
        $this->patchJson($url, self::CANCEL_EVENT)->assertOk();
        $this->patchJson($url, self::CANCEL_EVENT)->assertOk();

        $notifications = Notification::query()->orderBy('recipient_id')->get();
        $this->assertSame([$both->id, $other->id], $notifications->pluck('recipient_id')->all());
        foreach ($notifications as $notification) {
            $this->assertSame(NotificationType::EventCancelled, $notification->type);
            $this->assertNull($notification->schedule_id);
            $this->assertSame('Sự kiện “Hội thảo EventHub” đã bị hủy.', $notification->message);
        }
    }

    public function test_schedule_update_notifies_active_participants_once_per_affected_schedule(): void
    {
        [$owner, $event] = $this->event();
        $first = $this->schedule($event);
        $second = $this->schedule($event, ['date' => '2030-12-04']);
        $participant = User::factory()->create();
        $this->register($first, $participant);
        $this->register($first, User::factory()->create(), cancelled: true);
        $this->register($second, User::factory()->create());

        $changed = $this->scheduleInput($first, [
            'date' => '05-12-2030',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Hội trường B',
        ]);
        $schedules = [$changed, $this->scheduleInput($second)];

        Sanctum::actingAs($owner);
        $url = "/api/v1/events/{$event->id}";
        $this->patchJson($url, ['version' => 1, 'schedules' => $schedules])->assertOk();
        $this->patchJson($url, ['version' => 1, 'schedules' => $schedules])->assertConflict();
        $this->patchJson($url, ['version' => 2, 'schedules' => [
            [...$changed, 'capacity' => 4],
            $this->scheduleInput($second),
        ]])->assertOk();

        $notification = Notification::query()->sole();
        $this->assertSame($participant->id, $notification->recipient_id);
        $this->assertSame($first->id, $notification->schedule_id);
        $this->assertSame(NotificationType::ScheduleUpdated, $notification->type);
        $this->assertStringContainsString('Buổi ngày 03-12-2030', $notification->message);
        $this->assertStringContainsString('05-12-2030', $notification->message);
        $this->assertStringContainsString('10:00:00–12:00:00', $notification->message);
        $this->assertStringContainsString('Hội trường B', $notification->message);
    }

    public function test_changing_only_the_map_pin_notifies_the_participant(): void
    {
        [$owner, $event] = $this->event();
        $schedule = $this->schedule($event, ['google_place_id' => 'ChIJvenueA']);
        $participant = User::factory()->create();
        $this->register($schedule, $participant);

        Sanctum::actingAs($owner);
        $url = "/api/v1/events/{$event->id}";
        $this->patchJson($url, ['version' => 1, 'schedules' => [$this->scheduleInput($schedule)]])->assertOk();
        $this->assertDatabaseCount('notifications', 0);

        $this->patchJson($url, ['version' => 2, 'schedules' => [
            $this->scheduleInput($schedule, ['google_place_id' => 'ChIJvenueB']),
        ]])->assertOk();

        $notification = Notification::query()->sole();
        $this->assertSame($participant->id, $notification->recipient_id);
        $this->assertStringContainsString('điểm chỉ đường đã thay đổi', $notification->message);
    }

    public function test_failed_event_save_rolls_back_schedule_and_pending_notification(): void
    {
        [$owner, $event] = $this->event();
        $schedule = $this->schedule($event);
        $this->register($schedule, User::factory()->create());

        $notificationWasPending = false;
        Event::saving(function () use (&$notificationWasPending): bool {
            $notificationWasPending = Notification::query()->exists();

            return false;
        });

        Sanctum::actingAs($owner);
        $this->patchJson("/api/v1/events/{$event->id}", ['version' => 1, 'schedules' => [
            $this->scheduleInput($schedule, ['location' => 'Hội trường B']),
        ]])->assertInternalServerError();

        $this->assertTrue($notificationWasPending);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseHas('schedules', ['id' => $schedule->id, 'location' => 'Hội trường A']);
    }

    public function test_notifications_keep_their_message_after_event_deletion(): void
    {
        [$owner, $event] = $this->event();
        $schedule = $this->schedule($event);
        $participant = User::factory()->create();
        $eventUrl = "/api/v1/events/{$event->id}";
        $registrationUrl = $this->registrationUrl($schedule);

        Sanctum::actingAs($participant);
        $this->postJson($registrationUrl)->assertCreated();
        Sanctum::actingAs($owner);
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertOk();

        $originalMessages = Notification::query()->orderBy('id')->pluck('message', 'id')->all();
        Sanctum::actingAs($participant);
        $this->patchJson($registrationUrl, self::CANCEL_REGISTRATION)->assertOk();
        Sanctum::actingAs($owner);
        $this->deleteJson($eventUrl)->assertOk();

        $this->assertDatabaseMissing('schedules', ['id' => $schedule->id]);
        $this->assertSame($originalMessages, Notification::query()->orderBy('id')->pluck('message', 'id')->all());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(2, Notification::query()->whereNull('schedule_id')->count());
    }

    private function event(): array
    {
        $owner = User::factory()->create();
        $event = Event::query()->create([
            'creator_id' => $owner->id,
            'title' => 'Hội thảo EventHub',
            'description' => 'Sự kiện dùng để kiểm tra thông báo.',
        ]);

        return [$owner, $event];
    }

    private function schedule(Event $event, array $overrides = []): Schedule
    {
        return $event->schedules()->create([
            'date' => '2030-12-03',
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'location' => 'Hội trường A',
            'capacity' => 3,
            ...$overrides,
        ]);
    }

    private function scheduleInput(Schedule $schedule, array $overrides = []): array
    {
        return [
            ...$schedule->only(['id', 'start_time', 'end_time', 'location', 'capacity']),
            'date' => app(BusinessClock::class)->formatDate($schedule->date),
            ...$overrides,
        ];
    }

    private function register(Schedule $schedule, User $participant, bool $cancelled = false): void
    {
        $now = now('UTC');
        $schedule->registrations()->create([
            'user_id' => $participant->id,
            'registered_at' => $now,
            'cancelled_at' => $cancelled ? $now : null,
        ]);
    }

    private function registrationUrl(Schedule $schedule): string
    {
        return "/api/v1/schedules/{$schedule->id}/registration";
    }
}

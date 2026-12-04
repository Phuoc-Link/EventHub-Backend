<?php

namespace Tests\Feature;

use App\Enums\NotificationType;
use App\Models\Event;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationReadTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/notifications';

    public function test_all_notification_routes_require_sign_in(): void
    {
        $this->getJson(self::URL)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson(self::URL.'/unread-count')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->patchJson(self::URL.'/read-all')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->patchJson(self::URL.'/1/read')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_inbox_only_lists_recipient_notifications_with_stable_pagination_and_schedule_link(): void
    {
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $event = Event::query()->create([
            'creator_id' => $recipient->id,
            'title' => 'Sự kiện thử nghiệm',
            'description' => 'Mô tả sự kiện',
        ]);
        $schedule = $event->schedules()->create([
            'date' => '2032-06-21',
            'start_time' => '08:00:00',
            'end_time' => '09:00:00',
            'location' => 'Hội trường',
            'capacity' => 30,
        ]);

        for ($i = 0; $i < 19; $i++) {
            $sameTime = $this->notification($recipient);
        }
        $latest = $this->notification($recipient, $schedule);
        $oldest = $this->notification($recipient, createdAt: '2032-06-19 17:30:00');
        $this->notification($otherRecipient, createdAt: '2032-06-20 04:00:00');
        Sanctum::actingAs($recipient);

        $this->getJson(self::URL)->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 20, 'last_page' => 2, 'total' => 21])
            ->assertJsonPath('links.next', url(self::URL.'?page=2'))
            ->assertJsonPath('data.0', [
                'id' => $latest->id,
                'type' => NotificationType::ScheduleRegistered->value,
                'message' => $latest->message,
                'schedule_id' => $schedule->id,
                'event_id' => $event->id,
                'created_at' => '20-06-2032 10:00:00',
                'read_at' => null,
            ])
            ->assertJsonPath('data.1.id', $sameTime->id);
        $this->getJson(self::URL.'?page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $oldest->id);
        $this->getJson(self::URL.'?page=3')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('links.prev', null);
        $this->getJson(self::URL.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');

        // Bỏ liên kết buổi vẫn giữ nội dung thông báo để người nhận đọc lại.
        $schedule->delete();
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.0.id', $latest->id)
            ->assertJsonPath('data.0.message', $latest->message)
            ->assertJsonPath('data.0.schedule_id', null)
            ->assertJsonPath('data.0.event_id', null);
    }

    public function test_marking_notifications_read_is_scoped_and_preserves_the_first_read_time(): void
    {
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $first = $this->notification($recipient, type: NotificationType::EventCancelled);
        $second = $this->notification($recipient);
        $other = $this->notification($otherRecipient);
        Sanctum::actingAs($recipient);

        $this->getJson(self::URL.'/unread-count')->assertOk()->assertExactJson(['data' => ['unread_count' => 2]]);
        $this->patchJson(self::URL.'/'.$other->id.'/read')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->patchJson(self::URL.'/99999999/read')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->patchJson(self::URL.'/'.$first->id.'/read', ['recipient_id' => $otherRecipient->id])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_id');
        $this->patchJson(self::URL.'/read-all', ['recipient_id' => $otherRecipient->id])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_id');

        $this->travelTo(Carbon::parse('2032-06-20 12:30:00', 'UTC'));
        $this->patch(self::URL.'/'.$first->id.'/read', headers: ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.type', NotificationType::EventCancelled->value)
            ->assertJsonPath('data.read_at', '20-06-2032 19:30:00');

        $this->travelTo(Carbon::parse('2032-06-20 12:31:00', 'UTC'));
        $this->patchJson(self::URL.'/'.$first->id.'/read')->assertOk()
            ->assertJsonPath('data.read_at', '20-06-2032 19:30:00');
        $this->getJson(self::URL.'/unread-count')->assertOk()->assertExactJson(['data' => ['unread_count' => 1]]);

        $this->patchJson(self::URL.'/read-all')->assertOk()->assertExactJson(['data' => ['unread_count' => 0]]);
        $this->travelTo(Carbon::parse('2032-06-20 12:32:00', 'UTC'));
        $this->patchJson(self::URL.'/read-all')->assertOk()->assertExactJson(['data' => ['unread_count' => 0]]);

        $this->assertEquals('2032-06-20 12:30:00', $first->refresh()->read_at->format('Y-m-d H:i:s'));
        $this->assertEquals('2032-06-20 12:31:00', $second->refresh()->read_at->format('Y-m-d H:i:s'));
        $this->assertNull($other->refresh()->read_at);
    }

    private function notification(
        User $recipient,
        ?Schedule $schedule = null,
        string $createdAt = '2032-06-20 03:00:00',
        NotificationType $type = NotificationType::ScheduleRegistered,
    ): Notification {
        return Notification::query()->create([
            'recipient_id' => $recipient->id,
            'schedule_id' => $schedule?->id,
            'type' => $type,
            'message' => 'Thông báo thử nghiệm',
            'created_at' => $createdAt,
        ]);
    }
}

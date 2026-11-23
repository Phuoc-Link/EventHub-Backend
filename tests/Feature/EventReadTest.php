<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_searches_across_days_and_keeps_the_first_unfinished_schedule(): void
    {
        $this->travelTo(Carbon::parse('2031-04-23 09:00:00', 'Asia/Ho_Chi_Minh'));
        $owner = User::factory()->create();
        $event = $this->event($owner, 'Chương trình 50%_ \!');
        $this->schedule($event, '2031-04-22');
        $representative = $this->schedule($event, '2031-04-23', '08:00:00', '10:00:00', 'Hội trường Ánh Sao');
        $this->schedule($event, '2031-04-24');
        $other = $this->event($owner, 'Chương trình 50XA thường');
        $this->schedule($other, '2031-04-24');

        $this->getJson('/api/v1/events')->assertUnauthorized();
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/events?'.http_build_query([
            'q' => 'HOI TRUONG ANH SAO',
            'start_date' => '24-04-2031',
            'end_date' => '24-04-2031',
        ]))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $event->id)
            ->assertJsonPath('data.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.0.representative_schedule.id', $representative->id);

        foreach (['%', '_', '\\', '!'] as $literal) {
            $this->getJson('/api/v1/events?'.http_build_query(['q' => $literal]))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $event->id);
        }
    }

    public function test_discovery_and_detail_agree_at_the_exact_start_and_end(): void
    {
        $owner = User::factory()->create();
        Sanctum::actingAs(User::factory()->create());
        $event = $this->event($owner, 'Ngày đầu năm');
        $this->schedule($event, '2032-01-01', '00:00:00', '00:05:00');
        $url = '/api/v1/events/'.$event->id;

        $this->travelTo(Carbon::parse('2031-12-31 16:59:59', 'UTC'));
        $this->getJson('/api/v1/events?status=mo_dang_ky')->assertOk()->assertJsonPath('data.0.status', 'mo_dang_ky');
        $this->getJson($url)->assertOk()->assertJsonPath('data.schedules.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.schedules.0.can_register', true);

        $this->travelTo(Carbon::parse('2031-12-31 17:00:00', 'UTC'));
        $this->getJson('/api/v1/events?status=dong_dang_ky')->assertOk()->assertJsonPath('data.0.status', 'dong_dang_ky');
        $this->getJson('/api/v1/events?status=mo_dang_ky')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'dong_dang_ky')
            ->assertJsonPath('data.schedules.0.status', 'dang_dien_ra')
            ->assertJsonPath('data.schedules.0.date', '01-01-2032')
            ->assertJsonPath('data.schedules.0.can_register', false);

        $this->travelTo(Carbon::parse('2031-12-31 17:05:00', 'UTC'));
        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/events?status=da_ket_thuc')->assertOk()->assertJsonPath('data.0.status', 'da_ket_thuc');
        $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'da_ket_thuc')
            ->assertJsonPath('data.schedules.0.status', 'da_ket_thuc');
    }

    public function test_cancelled_event_preserves_personal_registration_and_derives_owner_flags(): void
    {
        $this->travelTo(Carbon::parse('2031-04-23 09:00:00', 'Asia/Ho_Chi_Minh'));
        $owner = User::factory()->create();
        $activeViewer = User::factory()->create();
        $cancelledViewer = User::factory()->create();
        $event = $this->event($owner, 'Sự kiện đã hủy', ['cancelled_at' => '2031-04-22 02:30:00']);
        $schedule = $this->schedule($event, '2031-04-24');
        $registration = $schedule->registrations()->create([
            'user_id' => $activeViewer->id,
            'registered_at' => '2031-04-20 03:00:00',
        ]);
        $schedule->registrations()->create([
            'user_id' => $cancelledViewer->id,
            'registered_at' => '2031-04-20 03:00:00',
            'cancelled_at' => '2031-04-21 03:00:00',
        ]);
        $url = '/api/v1/events/'.$event->id;

        Sanctum::actingAs($activeViewer);
        $this->getJson('/api/v1/events')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/events?status=da_huy')->assertOk()
            ->assertJsonPath('data.0.cancelled_at', '22-04-2031 09:30:00')
            ->assertJsonPath('data.0.representative_schedule.id', $schedule->id);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.creator.email', $owner->email)
            ->assertJsonMissingPath('data.creator.role')
            ->assertJsonPath('data.schedules.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.schedules.0.registered_count', 1)
            ->assertJsonPath('data.schedules.0.remaining_slots', 9)
            ->assertJsonPath('data.schedules.0.my_registration.id', $registration->id)
            ->assertJsonPath('data.schedules.0.my_registration.registered_at', '20-04-2031 10:00:00')
            ->assertJsonPath('data.schedules.0.can_register', false)
            ->assertJsonPath('data.schedules.0.can_cancel_registration', true)
            ->assertJsonPath('data.can_edit', false);

        $this->travelTo(Carbon::parse('2031-04-24 12:00:00', 'Asia/Ho_Chi_Minh'));
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.schedules.0.status', 'da_ket_thuc')
            ->assertJsonPath('data.schedules.0.can_cancel_registration', true);

        Sanctum::actingAs($cancelledViewer);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.schedules.0.my_registration.status', 'da_huy_dang_ky')
            ->assertJsonPath('data.schedules.0.can_cancel_registration', false);

        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_delete', false);
        $registration->update(['cancelled_at' => '2031-04-23 03:00:00']);
        $this->getJson('/api/v1/me/events')->assertOk()
            ->assertJsonPath('data.0.id', $event->id)
            ->assertJsonPath('data.0.can_delete', true)
            ->assertJsonPath('data.0.schedules.0.my_registration', null)
            ->assertJsonPath('data.0.schedules.0.registered_count', 0);
    }

    public function test_full_future_schedule_is_closed_but_editable_and_can_be_representative(): void
    {
        $this->travelTo(Carbon::parse('2031-04-23 09:00:00', 'Asia/Ho_Chi_Minh'));
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $event = $this->event($owner, 'Buổi đã đầy');
        $fullSchedule = $this->schedule($event, '2031-04-24', capacity: 1);
        $fullSchedule->registrations()->create(['user_id' => $other->id, 'registered_at' => '2031-04-20 03:00:00']);
        $this->schedule($this->event($other, 'Sự kiện của tài khoản khác'), '2031-04-24');
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/events?status=dong_dang_ky')->assertOk()
            ->assertJsonPath('data.0.id', $event->id)
            ->assertJsonPath('data.0.representative_schedule.id', $fullSchedule->id);
        $this->getJson('/api/v1/me/events')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'dong_dang_ky')
            ->assertJsonPath('data.0.can_edit', true)
            ->assertJsonPath('data.0.can_cancel_event', true)
            ->assertJsonPath('data.0.schedules.0.remaining_slots', 0)
            ->assertJsonPath('data.0.schedules.0.can_register', false);

        $this->schedule($event, '2031-04-25');
        $this->getJson('/api/v1/events?status=mo_dang_ky')->assertOk()
            ->assertJsonPath('data.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.0.representative_schedule.id', $fullSchedule->id);
    }

    public function test_discovery_paginates_after_filtering_with_stable_order_and_preserves_query(): void
    {
        $this->travelTo(Carbon::parse('2031-04-23 09:00:00', 'Asia/Ho_Chi_Minh'));
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $matching = [];

        for ($i = 1; $i <= 21; $i++) {
            $event = $this->event($owner, 'Sự kiện ví dụ '.$i);
            $matching[] = $event->id;
            $this->schedule($event, '2031-04-24');
        }

        $unrelated = $this->event($owner, 'Tên khác');
        $this->schedule($unrelated, '2031-04-24');

        $first = $this->getJson('/api/v1/events?'.http_build_query(['q' => 'vi du']))
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('data.0.id', $matching[0])
            ->assertJsonPath('data.19.id', $matching[19]);
        parse_str(parse_url($first->json('links.next'), PHP_URL_QUERY), $nextQuery);
        $this->assertSame(['q' => 'vi du', 'page' => '2'], $nextQuery);

        $this->getJson('/api/v1/events?'.http_build_query(['q' => 'vi du', 'page' => 2]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matching[20]);
        $this->getJson('/api/v1/events?'.http_build_query(['q' => 'vi du', 'page' => 3]))
            ->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('links.prev', null)->assertJsonPath('links.next', null);
        $this->getJson('/api/v1/events?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/v1/events?start_date=31-02-2031')->assertUnprocessable()->assertJsonValidationErrors('start_date');
    }

    private function event(User $owner, string $title, array $extra = []): Event
    {
        return Event::query()->create([
            'creator_id' => $owner->id,
            'title' => $title,
            'description' => 'Mô tả sự kiện',
            ...$extra,
        ]);
    }

    private function schedule(
        Event $event,
        string $date,
        string $start = '09:00:00',
        string $end = '11:00:00',
        string $location = 'Phòng họp',
        int $capacity = 10,
    ): Schedule {
        return $event->schedules()->create([
            'date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'location' => $location,
            'capacity' => $capacity,
        ]);
    }
}

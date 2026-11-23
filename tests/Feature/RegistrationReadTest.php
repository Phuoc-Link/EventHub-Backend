<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Schedule;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RegistrationReadTest extends TestCase
{
    use RefreshDatabase;

    private const MINE = '/api/v1/me/registrations';

    public function test_personal_list_shows_only_active_schedules_and_uses_the_status_of_the_whole_event(): void
    {
        $this->travelTo(Carbon::parse('2032-01-03 10:00:00', BusinessClock::TIMEZONE));
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $other = User::factory()->create();

        $openEvent = $this->event($owner);
        $this->schedule($openEvent, '2031-12-31');
        $past = $this->schedule($openEvent, '2032-01-01');
        $future = $this->schedule($openEvent, '2032-01-05');
        $active = $this->registration($past, $viewer, '2031-12-30 03:00:00');
        $this->registration($past, $other, '2031-12-30 04:00:00');
        $this->registration($future, $viewer, '2031-12-31 04:00:00', '2032-01-01 04:00:00');

        $cancelledEvent = $this->event($owner, ['cancelled_at' => '2032-01-02 10:00:00']);
        $cancelledSchedule = $this->schedule($cancelledEvent, '2032-01-01');
        $this->registration($cancelledSchedule, $viewer, '2031-12-29 03:00:00');

        $otherSchedule = $this->schedule($this->event($owner), '2032-01-05');
        $this->registration($otherSchedule, $other, '2031-12-30 05:00:00');

        $this->getJson(self::MINE)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        Sanctum::actingAs($viewer);

        $this->getJson(self::MINE)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $openEvent->id)
            ->assertJsonPath('data.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.0.image_url', null)
            ->assertJsonPath('data.0.cancelled_at', null)
            ->assertJsonMissingPath('data.0.can_edit')
            ->assertJsonMissingPath('data.0.can_cancel_event')
            ->assertJsonMissingPath('data.0.can_delete')
            ->assertJsonMissingPath('data.0.creator')
            ->assertJsonCount(1, 'data.0.schedules')
            ->assertJsonPath('data.0.schedules.0.id', $past->id)
            ->assertJsonPath('data.0.schedules.0.status', 'da_ket_thuc')
            ->assertJsonPath('data.0.schedules.0.registered_count', 2)
            ->assertJsonPath('data.0.schedules.0.remaining_slots', 28)
            ->assertJsonPath('data.0.schedules.0.can_register', false)
            ->assertJsonPath('data.0.schedules.0.can_cancel_registration', false)
            ->assertJsonPath('data.0.schedules.0.my_registration', [
                'id' => $active->id,
                'schedule_id' => $past->id,
                'status' => 'da_dang_ky',
                'registered_at' => '30-12-2031 10:00:00',
                'cancelled_at' => null,
            ])
            ->assertJsonPath('data.1.id', $cancelledEvent->id)
            ->assertJsonPath('data.1.status', 'da_huy')
            ->assertJsonPath('data.1.cancelled_at', '02-01-2032 17:00:00')
            ->assertJsonPath('data.1.schedules.0.status', 'da_ket_thuc')
            ->assertJsonPath('data.1.schedules.0.can_cancel_registration', true);

        $this->getJson('/api/v1/events/'.$openEvent->id)->assertOk()->assertJsonPath('data.status', 'mo_dang_ky');
        $this->getJson(self::MINE.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_personal_list_paginates_events_by_latest_active_registration_and_uses_event_id_to_break_ties(): void
    {
        $this->travelTo(Carbon::parse('2032-01-01 10:00:00', BusinessClock::TIMEZONE));
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        Sanctum::actingAs($viewer);
        $events = [];

        for ($i = 0; $i < 21; $i++) {
            $events[] = $event = $this->event($owner);
            $this->registration($this->schedule($event, '2032-01-03'), $viewer, '2031-12-25 03:00:00');
        }

        // Đăng ký sau nằm ở buổi có ngày tổ chức sớm hơn. Sắp xếp thẻ và lịch độc lập.
        $earlierSchedule = $this->schedule($events[0], '2032-01-02');
        $this->registration($earlierSchedule, $viewer, '2031-12-26 03:00:00');
        $this->registration($this->schedule($events[1], '2032-01-04'), $viewer, '2031-12-27 03:00:00', '2031-12-28 03:00:00');

        $this->getJson(self::MINE)->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 20, 'last_page' => 2, 'total' => 21])
            ->assertJsonPath('links.next', url(self::MINE.'?page=2'))
            ->assertJsonPath('data.0.id', $events[0]->id)
            ->assertJsonCount(2, 'data.0.schedules')
            ->assertJsonPath('data.0.schedules.0.id', $earlierSchedule->id)
            ->assertJsonPath('data.0.schedules.1.date', '03-01-2032')
            ->assertJsonPath('data.1.id', $events[20]->id)
            ->assertJsonPath('data.19.id', $events[2]->id);
        $this->getJson(self::MINE.'?page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $events[1]->id)
            ->assertJsonCount(1, 'data.0.schedules');
        $this->getJson(self::MINE.'?page=3')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.current_page', 3)
            ->assertJsonPath('links.prev', null)
            ->assertJsonPath('links.next', null);

        Sanctum::actingAs($owner);
        $this->getJson(self::MINE)->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta', ['current_page' => 1, 'per_page' => 20, 'last_page' => 1, 'total' => 0]);
    }

    public function test_only_owner_lists_active_participants_with_stable_pagination_even_after_the_event_is_cancelled(): void
    {
        $this->travelTo(Carbon::parse('2032-01-03 10:00:00', BusinessClock::TIMEZONE));
        $owner = User::factory()->create();
        $event = $this->event($owner, ['cancelled_at' => '2031-12-31 10:00:00']);
        $schedule = $this->schedule($event, '2032-01-01');
        $url = '/api/v1/schedules/'.$schedule->id.'/registrations';

        $users = User::factory()->count(21)->create();
        $registrations = $users->map(fn (User $user, int $index) => $this->registration(
            $schedule,
            $user,
            $index === 0 ? '2031-12-30 05:00:00' : '2031-12-29 05:00:00',
        ));
        $cancelled = User::factory()->create();
        $this->registration($schedule, $cancelled, '2031-12-31 05:00:00', '2031-12-31 06:00:00');
        $this->registration($this->schedule($event, '2032-01-02'), $cancelled, '2031-12-31 05:00:00');

        $this->getJson($url)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        Sanctum::actingAs($users[0]);
        $this->getJson($url)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')->assertJsonMissingPath('data');
        Sanctum::actingAs($owner);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('meta.total', 21)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('data.0', [
                'id' => $registrations[0]->id,
                'user' => ['id' => $users[0]->id, 'full_name' => $users[0]->full_name, 'email' => $users[0]->email],
                'registered_at' => '30-12-2031 12:00:00',
            ])
            ->assertJsonPath('data.1.id', $registrations[20]->id)
            ->assertJsonPath('data.19.id', $registrations[2]->id)
            ->assertJsonMissing(['email' => $cancelled->email]);
        $this->getJson($url.'?page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $registrations[1]->id)
            ->assertJsonPath('links.prev', url($url.'?page=1'));
        $this->getJson($url.'?page=abc')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/v1/schedules/99999999/registrations')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    }

    private function event(User $owner, array $extra = []): Event
    {
        return Event::query()->create([
            'creator_id' => $owner->id,
            'title' => 'Sự kiện thử nghiệm',
            'description' => 'Mô tả sự kiện',
            ...$extra,
        ]);
    }

    private function schedule(Event $event, string $date): Schedule
    {
        return $event->schedules()->create([
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'location' => 'Hội trường A',
            'capacity' => 30,
        ]);
    }

    private function registration(Schedule $schedule, User $user, string $registeredAt, ?string $cancelledAt = null): Registration
    {
        return $schedule->registrations()->create([
            'user_id' => $user->id,
            'registered_at' => $registeredAt,
            'cancelled_at' => $cancelledAt,
        ]);
    }
}

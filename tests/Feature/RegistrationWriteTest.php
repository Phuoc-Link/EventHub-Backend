<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistrationWriteTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = '/api/v1/events';

    private const MINE = '/api/v1/me/registrations';

    private const CANCEL = ['status' => 'da_huy_dang_ky'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/axnC1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2031-01-05 08:50:00', BusinessClock::TIMEZONE));
    }

    public function test_a_new_account_finds_an_event_and_registers_for_two_independent_schedules(): void
    {
        config(['filesystems.image_disk' => 'public']);
        Storage::fake('public', ['url' => 'http://localhost/storage']);
        $this->authenticate(User::factory()->create());
        $payload = $this->eventPayload(1);
        $created = $this->post(self::EVENTS, [
            ...$payload,
            'schedules' => json_encode($payload['schedules'], JSON_THROW_ON_ERROR),
            'image' => UploadedFile::fake()->createWithContent('cover.png', base64_decode(self::PNG, true)),
        ], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data; boundary=eventhub'])
            ->assertCreated()->json('data');
        $event = self::EVENTS.'/'.$created['id'];
        [$first, $second] = array_column($created['schedules'], 'id');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $credentials = ['email' => 'participant@example.test', 'password' => 'password123'];
        $participant = $this->postJson('/api/v1/register', [
            ...$credentials,
            'password_confirmation' => 'password123',
            'full_name' => 'Nguyễn An',
        ])->assertCreated()->json('data.id');
        $token = $this->postJson('/api/v1/login', $credentials)->assertOk()->json('data.token');
        $this->withToken($token);

        $this->assertNotNull($created['image_url']);
        $this->getJson(self::EVENTS.'?'.http_build_query(['q' => $payload['title']]))->assertOk()
            ->assertJsonPath('data.0.id', $created['id'])
            ->assertJsonPath('data.0.image_url', $created['image_url']);
        $this->getJson($event)->assertOk()
            ->assertJsonPath('data.image_url', $created['image_url'])
            ->assertJsonPath('data.schedules.0.can_register', true)
            ->assertJsonPath('data.schedules.1.can_register', true);

        $firstRegistration = $this->postJson($this->registrationUrl($first))->assertCreated()->json('data');
        $this->postJson($this->registrationUrl($first))->assertOk()->assertExactJson(['data' => $firstRegistration]);
        $secondRegistration = $this->postJson($this->registrationUrl($second))->assertCreated()->json('data');
        $this->assertNotSame($firstRegistration['id'], $secondRegistration['id']);
        $this->getJson(self::MINE)->assertOk()
            ->assertJsonCount(2, 'data.0.schedules')
            ->assertJsonPath('data.0.schedules.0.status', 'dong_dang_ky')
            ->assertJsonPath('data.0.schedules.1.my_registration.id', $secondRegistration['id']);

        // Hủy buổi đã đầy mở lại chỗ và giữ nguyên đăng ký ở buổi còn lại.
        $this->travel(1)->minutes();
        $this->patchJson($this->registrationUrl($first), self::CANCEL)->assertOk()->assertExactJson([
            'data' => [...$firstRegistration, 'status' => 'da_huy_dang_ky', 'cancelled_at' => '05-01-2031 08:51:00'],
        ]);
        $this->getJson(self::MINE)->assertOk()
            ->assertJsonCount(1, 'data.0.schedules')
            ->assertJsonPath('data.0.schedules.0.id', $second);
        $this->getJson($event)->assertOk()
            ->assertJsonPath('data.schedules.0.status', 'mo_dang_ky')
            ->assertJsonPath('data.schedules.0.remaining_slots', 1)
            ->assertJsonPath('data.schedules.0.can_register', true)
            ->assertJsonPath('data.version', 1);

        $this->travel(1)->minutes();
        $this->postJson($this->registrationUrl($first))->assertOk()->assertExactJson([
            'data' => [...$firstRegistration, 'registered_at' => '05-01-2031 08:52:00'],
        ]);
        $this->assertDatabaseHas('registrations', [
            'id' => $firstRegistration['id'],
            'user_id' => $participant,
            'registered_at' => '2031-01-05 01:52:00',
            'cancelled_at' => null,
        ]);
        $this->assertDatabaseCount('registrations', 2);
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'version' => 1]);
    }

    public function test_start_time_blocks_new_registrations_and_active_cancellations_but_allows_repeats(): void
    {
        $event = $this->createEvent(User::factory()->create(), firstCapacity: 2);
        $url = $this->registrationUrl($event['schedules'][0]['id']);
        [$active, $cancelled, $newUser] = User::factory()->count(3)->create()->all();

        $this->authenticate($active);
        $first = $this->postJson($url)->assertCreated()->json('data');
        $this->authenticate($cancelled);
        $this->postJson($url)->assertCreated();
        $this->authenticate($newUser);
        $this->postJson($url)->assertConflict()->assertJsonPath('code', 'SCHEDULE_FULL');

        $this->travelTo(Carbon::parse('2031-01-05 08:59:59', BusinessClock::TIMEZONE));
        $this->authenticate($cancelled);
        $second = $this->patchJson($url, self::CANCEL)->assertOk()->json('data');

        // Ngay đúng giờ bắt đầu, chỉ yêu cầu lặp lại mới trả kết quả đã có.
        $this->travelTo(Carbon::parse('2031-01-05 09:00:00', BusinessClock::TIMEZONE));
        $this->patchJson($url, self::CANCEL)->assertOk()->assertExactJson(['data' => $second]);
        $this->postJson($url)->assertConflict()->assertJsonPath('code', 'SCHEDULE_ALREADY_STARTED');
        $this->authenticate($active);
        $this->postJson($url)->assertOk()->assertExactJson(['data' => $first]);
        $this->patchJson($url, self::CANCEL)->assertConflict()->assertJsonPath('code', 'SCHEDULE_ALREADY_STARTED');
        $this->authenticate($newUser);
        $this->postJson($url)->assertConflict()->assertJsonPath('code', 'SCHEDULE_ALREADY_STARTED');

        $this->assertDatabaseHas('registrations', ['id' => $first['id'], 'cancelled_at' => null]);
        $this->assertDatabaseHas('registrations', ['id' => $second['id'], 'cancelled_at' => '2031-01-05 01:59:59']);
        $this->assertDatabaseCount('registrations', 2);
        $this->assertDatabaseHas('events', ['id' => $event['id'], 'version' => 1]);
    }

    public function test_cancelled_events_return_active_registrations_but_block_reactivation(): void
    {
        $owner = User::factory()->create();
        $event = $this->createEvent($owner, firstCapacity: 2);
        $url = $this->registrationUrl($event['schedules'][0]['id']);
        [$active, $cancelled] = User::factory()->count(2)->create()->all();

        $this->authenticate($active);
        $first = $this->postJson($url)->assertCreated()->json('data');
        $this->authenticate($cancelled);
        $this->postJson($url)->assertCreated();
        $second = $this->patchJson($url, self::CANCEL)->assertOk()->json('data');
        $this->authenticate($owner);
        $this->patchJson(self::EVENTS.'/'.$event['id'], ['status' => 'da_huy'])
            ->assertOk()->assertJsonPath('data.version', 2);

        $this->travelTo(Carbon::parse('2031-01-05 11:00:00', BusinessClock::TIMEZONE));
        $this->authenticate($active);
        $this->postJson($url)->assertOk()->assertExactJson(['data' => $first]);
        $this->authenticate($cancelled);
        $this->postJson($url)->assertConflict()->assertJsonPath('code', 'EVENT_CANCELLED');
        $this->patchJson($url, self::CANCEL)->assertOk()->assertExactJson(['data' => $second]);
        $this->assertDatabaseHas('registrations', ['id' => $first['id'], 'cancelled_at' => null]);
        $this->assertDatabaseHas('registrations', ['id' => $second['id'], 'cancelled_at' => '2031-01-05 01:50:00']);
        $this->assertDatabaseHas('events', ['id' => $event['id'], 'version' => 2]);
    }

    public function test_registration_mutations_check_authentication_payload_and_ownership(): void
    {
        $missing = $this->registrationUrl(99999999);
        $this->postJson($missing)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->patchJson($missing, ['status' => 'da_huy'])->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');

        $event = $this->createEvent(User::factory()->create());
        $url = $this->registrationUrl($event['schedules'][0]['id']);
        $this->postJson($url)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->postJson($missing)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->postJson($missing, ['user_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->patchJson($missing, self::CANCEL)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        $this->authenticate(User::factory()->create());
        foreach ([[], ['status' => 'da_huy'], ['status' => ' da_huy_dang_ky ']] as $payload) {
            $this->patchJson($url, $payload)->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors('status');
        }
        $this->patchJson($url, [...self::CANCEL, 'user_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->patch($url, self::CANCEL, ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson($url, self::CANCEL)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');

        $registration = $this->postJson($url)->assertCreated()->json('data');
        $this->authenticate(User::factory()->create());
        $this->patchJson($url, self::CANCEL)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->assertDatabaseHas('registrations', ['id' => $registration['id'], 'cancelled_at' => null]);
        $this->assertDatabaseCount('registrations', 1);
    }

    public function test_event_updates_preserve_real_registrations_and_reopen_the_schedule_after_cancellation(): void
    {
        $owner = User::factory()->create();
        $event = $this->createEvent($owner);
        $eventUrl = self::EVENTS.'/'.$event['id'];
        [$first, $second] = array_map(
            fn (array $schedule) => Arr::only($schedule, ['id', 'date', 'start_time', 'end_time', 'location', 'capacity']),
            $event['schedules'],
        );
        $url = $this->registrationUrl($first['id']);
        [$firstUser, $secondUser] = User::factory()->count(2)->create()->all();
        $this->authenticate($firstUser);
        $firstRegistration = $this->postJson($url)->assertCreated()->json('data');
        $this->authenticate($secondUser);
        $secondRegistration = $this->postJson($url)->assertCreated()->json('data');

        $this->authenticate($owner);
        $this->patchJson($eventUrl, ['version' => 1, 'schedules' => [$second]])
            ->assertConflict()->assertJsonPath('code', 'SCHEDULE_HAS_ACTIVE_REGISTRATIONS');
        $this->patchJson($eventUrl, ['version' => 1, 'schedules' => [[...$first, 'capacity' => 1], $second]])
            ->assertConflict()->assertJsonPath('code', 'CAPACITY_BELOW_ACTIVE_REGISTRATIONS');

        // Buổi còn sửa được nhưng giờ mới vẫn phải sau thời điểm gửi yêu cầu.
        foreach ([
            [...$first, 'date' => '04-01-2031'],
            [...$first, 'start_time' => '08:00:00'],
            [...$first, 'start_time' => '08:50:00'],
        ] as $pastSchedule) {
            $this->patchJson($eventUrl, ['version' => 1, 'schedules' => [$pastSchedule, $second]])
                ->assertUnprocessable()->assertJsonValidationErrors('schedules.0.start_time');
        }

        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.schedules.0.capacity', 3);
        $first = [
            ...$first,
            'date' => '07-01-2031',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'location' => 'Hội trường B',
            'capacity' => 2,
        ];
        $this->patchJson($eventUrl, ['version' => 1, 'schedules' => [$first, $second]])
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.1.status', 'dong_dang_ky');
        $this->authenticate($firstUser);
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.schedules.1.id', $first['id'])
            ->assertJsonPath('data.schedules.1.date', $first['date'])
            ->assertJsonPath('data.schedules.1.start_time', $first['start_time'])
            ->assertJsonPath('data.schedules.1.location', $first['location'])
            ->assertJsonPath('data.schedules.1.my_registration', $firstRegistration);
        $this->patchJson($url, self::CANCEL)->assertOk();
        $this->authenticate($secondUser);
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.1.my_registration', $secondRegistration)
            ->assertJsonPath('data.schedules.1.registered_count', 1)
            ->assertJsonPath('data.schedules.1.remaining_slots', 1)
            ->assertJsonPath('data.schedules.1.status', 'mo_dang_ky');
    }

    private function authenticate(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('test', ['*'], now('UTC')->addDays(30))->plainTextToken);
    }

    private function createEvent(User $owner, int $firstCapacity = 3): array
    {
        $this->authenticate($owner);

        return $this->postJson(self::EVENTS, $this->eventPayload($firstCapacity))->assertCreated()->json('data');
    }

    private function eventPayload(int $firstCapacity): array
    {
        $schedule = ['start_time' => '09:00:00', 'end_time' => '10:00:00', 'location' => 'Hội trường A'];

        return [
            'title' => 'Hội thảo EventHub',
            'description' => 'Nội dung hội thảo.',
            'schedules' => [
                ['date' => '05-01-2031', ...$schedule, 'capacity' => $firstCapacity],
                ['date' => '06-01-2031', ...$schedule, 'capacity' => 5],
            ],
        ];
    }

    private function registrationUrl(int $scheduleId): string
    {
        return '/api/v1/schedules/'.$scheduleId.'/registration';
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = '/api/v1/events';

    private const CANCEL_EVENT = ['status' => 'da_huy'];

    private const CANCEL_REGISTRATION = ['status' => 'da_huy_dang_ky'];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/axnC1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->at('2030-12-31 23:00:00');
        config(['filesystems.image_disk' => 'public']);
        Storage::fake('public', ['url' => 'http://localhost/storage']);
    }

    public function test_event_cancellation_keeps_past_sessions_and_existing_registrations(): void
    {
        $owner = $this->useAccount();
        $event = $this->postJson(self::EVENTS, $this->eventPayload())->assertCreated()->json('data');
        $eventUrl = self::EVENTS.'/'.$event['id'];
        [$first, $second] = $event['schedules'];
        $firstRegistrationUrl = "/api/v1/schedules/{$first['id']}/registration";
        $secondRegistrationUrl = "/api/v1/schedules/{$second['id']}/registration";

        $participant = $this->useAccount();
        $registration = $this->postJson($firstRegistrationUrl)->assertCreated()->json('data');
        $this->at('2031-01-01 10:00:00');

        // Buổi đầu đã kết thúc, chủ vẫn hủy được vì còn buổi chưa bắt đầu.
        $this->useAccount($owner);
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_cancel_event', true);
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertOk()
            ->assertJsonPath('data.status', 'da_huy')
            ->assertJsonPath('data.cancelled_at', '01-01-2031 10:00:00')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.0.status', 'da_ket_thuc')
            ->assertJsonPath('data.schedules.1.status', 'mo_dang_ky')
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_cancel_event', false)
            ->assertJsonPath('data.can_delete', false);
        $this->patchJson($eventUrl, ['version' => 1, 'title' => 'Tên mới'])
            ->assertConflict()->assertJsonPath('code', 'EVENT_VERSION_CONFLICT');
        $this->patchJson($eventUrl, ['version' => 2, 'title' => 'Tên mới'])
            ->assertConflict()->assertJsonPath('code', 'EVENT_CANCELLED');
        $this->assertDatabaseHas('events', ['id' => $event['id'], 'cancelled_at' => '2031-01-01 03:00:00', 'version' => 2]);

        $this->useAccount($participant);
        $this->getJson(self::EVENTS.'?status=da_huy')->assertOk()->assertJsonPath('data.0.id', $event['id']);
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.schedules.0.my_registration', $registration)
            ->assertJsonPath('data.schedules.0.can_cancel_registration', true)
            ->assertJsonPath('data.schedules.1.can_register', false);
        $this->postJson($firstRegistrationUrl)->assertOk()->assertJsonPath('data', $registration);
        $this->postJson($secondRegistrationUrl)->assertConflict()->assertJsonPath('code', 'EVENT_CANCELLED');

        $this->useAccount();
        $this->getJson(self::EVENTS.'?status=da_huy')->assertOk()->assertJsonPath('data.0.id', $event['id']);
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.schedules.0.can_cancel_registration', false)
            ->assertJsonPath('data.schedules.1.can_register', false);

        $this->at('2031-01-02 11:00:00');
        $this->useAccount($owner);
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.cancelled_at', '01-01-2031 10:00:00');
        $this->assertDatabaseHas('events', ['id' => $event['id'], 'cancelled_at' => '2031-01-01 03:00:00', 'version' => 2]);

        $this->useAccount($participant);
        $this->patchJson($firstRegistrationUrl, self::CANCEL_REGISTRATION)->assertOk()
            ->assertJsonPath('data.id', $registration['id'])
            ->assertJsonPath('data.registered_at', $registration['registered_at'])
            ->assertJsonPath('data.cancelled_at', '02-01-2031 11:00:00');
        $this->postJson($firstRegistrationUrl)->assertConflict()->assertJsonPath('code', 'EVENT_CANCELLED');
        $this->assertDatabaseHas('events', ['id' => $event['id'], 'version' => 2]);
    }

    public function test_deleting_a_cancelled_event_requires_all_registrations_to_be_cancelled(): void
    {
        $owner = $this->useAccount();
        $payload = $this->eventPayload();
        $payload['schedules'][0]['capacity'] = 1;
        $created = $this->post(self::EVENTS, [
            ...$payload,
            'schedules' => json_encode([$payload['schedules'][0]], JSON_THROW_ON_ERROR),
            'image' => UploadedFile::fake()->createWithContent('cover.png', base64_decode(self::PNG, true)),
        ], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'])->assertCreated()->json('data');
        $eventUrl = self::EVENTS.'/'.$created['id'];
        $schedule = $created['schedules'][0];
        $registrationUrl = "/api/v1/schedules/{$schedule['id']}/registration";
        $disk = Storage::disk('public');
        $cover = $disk->allFiles('events')[0];

        $this->deleteJson($eventUrl)->assertConflict()->assertJsonPath('code', 'EVENT_NOT_CANCELLED');

        $participant = $this->useAccount();
        $registration = $this->postJson($registrationUrl)->assertCreated()->json('data');
        $this->useAccount($owner);
        $this->getJson($eventUrl)->assertOk()->assertJsonPath('data.status', 'dong_dang_ky');
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertOk()
            ->assertJsonPath('data.schedules.0.registered_count', 1)
            ->assertJsonPath('data.can_delete', false);
        $this->deleteJson($eventUrl)->assertConflict()->assertJsonPath('code', 'EVENT_HAS_ACTIVE_REGISTRATIONS');
        $disk->assertExists($cover);

        $this->useAccount($participant);
        $this->patchJson($registrationUrl, self::CANCEL_REGISTRATION)->assertOk();
        $this->useAccount($owner);
        $this->getJson($eventUrl)->assertOk()->assertJsonPath('data.can_delete', true);
        $this->deleteJson($eventUrl)->assertOk()->assertExactJson(['data' => null]);
        $this->assertDatabaseMissing('registrations', ['id' => $registration['id']]);
        $this->assertDatabaseMissing('schedules', ['id' => $schedule['id']]);
        $this->assertDatabaseMissing('events', ['id' => $created['id']]);
        $disk->assertMissing($cover);

        $this->deleteJson($eventUrl)->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
        $this->getJson($eventUrl)->assertNotFound();
        $this->postJson($registrationUrl)->assertNotFound();
    }

    public function test_cancellation_and_deletion_validate_payload_and_owner_before_state(): void
    {
        $this->patchJson(self::EVENTS.'/1', self::CANCEL_EVENT)->assertUnauthorized();
        $this->deleteJson(self::EVENTS.'/1')->assertUnauthorized();
        $owner = $this->useAccount();
        $created = $this->postJson(self::EVENTS, $this->eventPayload())->assertCreated()->json('data');
        $eventUrl = self::EVENTS.'/'.$created['id'];

        $this->useAccount();
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->deleteJson($eventUrl)->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->patchJson($eventUrl, self::CANCEL_REGISTRATION)->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')->assertJsonValidationErrors('status');

        $this->useAccount($owner);
        $this->patchJson($eventUrl, [...self::CANCEL_EVENT, 'version' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('version');
        $this->patchJson($eventUrl, ['status' => ' da_huy '])->assertUnprocessable()->assertJsonValidationErrors('status');
        foreach ([self::CANCEL_EVENT, [...self::CANCEL_EVENT, '_method' => 'PATCH']] as $form) {
            $this->post($eventUrl, $form, ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'])
                ->assertUnprocessable()->assertJsonValidationErrors('status');
        }
        $this->deleteJson($eventUrl, self::CANCEL_EVENT)->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->patchJson(self::EVENTS.'/9999999', self::CANCEL_EVENT)->assertNotFound();
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'version' => 1, 'cancelled_at' => null]);
    }

    public function test_event_cancellation_is_locked_at_the_start_of_the_last_remaining_schedule(): void
    {
        $this->useAccount();
        $created = $this->postJson(self::EVENTS, $this->eventPayload())->assertCreated()->json('data');
        $eventUrl = self::EVENTS.'/'.$created['id'];
        $this->at('2031-01-02 08:59:59');
        $this->getJson($eventUrl)->assertOk()->assertJsonPath('data.can_cancel_event', true);

        $this->at('2031-01-02 09:00:00');
        $this->getJson($eventUrl)->assertOk()
            ->assertJsonPath('data.can_cancel_event', false)
            ->assertJsonPath('data.can_edit', false);
        $this->patchJson($eventUrl, self::CANCEL_EVENT)->assertConflict()->assertJsonPath('code', 'EVENT_LOCKED');
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'version' => 1, 'cancelled_at' => null]);
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, BusinessClock::TIMEZONE));
    }

    private function useAccount(?User $user = null): User
    {
        $user ??= User::factory()->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('test', ['*'], now()->addDays(30))->plainTextToken);

        return $user;
    }

    private function eventPayload(): array
    {
        $schedule = ['start_time' => '09:00:00', 'end_time' => '10:00:00', 'location' => 'Phòng A', 'capacity' => 2];

        return [
            'title' => 'Hội thảo Đăng ký',
            'description' => 'Hội thảo gồm hai buổi.',
            'schedules' => [
                ['date' => '01-01-2031', ...$schedule],
                ['date' => '02-01-2031', ...$schedule],
            ],
        ];
    }
}

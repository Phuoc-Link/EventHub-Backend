<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class EventWriteTest extends TestCase
{
    use RefreshDatabase;

    private const EVENTS = '/api/v1/events';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/axnC1sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2030-12-31 23:59:00', BusinessClock::TIMEZONE));
        config(['filesystems.image_disk' => 'public']);
        Storage::fake('public', ['url' => 'http://localhost/storage']);
    }

    public function test_create_saves_multiple_schedules_and_repeated_posts_create_independent_events(): void
    {
        $owner = $this->authenticate();
        $payload = $this->eventPayload([
            $this->schedule('01-01-2031', ['capacity' => 20]),
            $this->schedule('31-12-2030', ['start_time' => '23:59:01', 'end_time' => '23:59:59', 'capacity' => 7]),
        ]);

        $first = $this->postJson(self::EVENTS, $payload)
            ->assertCreated()
            ->assertJsonPath('data.creator.id', $owner->id)
            ->assertJsonPath('data.created_at', '31-12-2030 23:59:00')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.schedules.0.date', '31-12-2030')
            ->assertJsonPath('data.schedules.0.capacity', 7)
            ->assertJsonPath('data.schedules.1.date', '01-01-2031')
            ->assertJsonPath('data.schedules.1.capacity', 20);
        $second = $this->postJson(self::EVENTS, $payload)->assertCreated();

        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('events', 2);
        $this->assertDatabaseCount('schedules', 4);
        $this->assertDatabaseHas('events', [
            'id' => $first->json('data.id'),
            'creator_id' => $owner->id,
            'created_at' => '2030-12-31 16:59:00',
        ]);
        $this->assertDatabaseHas('schedules', [
            'event_id' => $first->json('data.id'),
            'date' => '2030-12-31',
            'start_time' => '23:59:01',
        ]);
    }

    public function test_create_rejects_invalid_schedules_without_saving_an_event(): void
    {
        $this->authenticate();
        $valid = $this->schedule('01-01-2031');

        foreach ([
            [[], 'schedules'],
            [array_fill(0, 31, $valid), 'schedules'],
            [[$valid, $valid], 'schedules.1.date'],
            [[$valid, $this->schedule('31-02-2031')], 'schedules.1.date'],
            [[$valid, $this->schedule('31-12-2030', ['start_time' => '23:59:00', 'end_time' => '23:59:59'])], 'schedules.1.start_time'],
            [[$valid, $this->schedule('02-01-2031', ['end_time' => '09:00:00'])], 'schedules.1.end_time'],
        ] as [$schedules, $field]) {
            $this->postJson(self::EVENTS, $this->eventPayload($schedules))
                ->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_FAILED')
                ->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_google_place_id_is_optional_and_older_updates_only_keep_matching_links(): void
    {
        $this->authenticate();
        $created = $this->createEvent([
            $this->schedule('01-01-2031', ['google_place_id' => 'ChIJvenueA']),
            $this->schedule('02-01-2031'),
        ]);
        $event = self::EVENTS.'/'.$created['id'];
        [$first, $second] = array_map($this->scheduleInput(...), $created['schedules']);

        $this->assertSame('ChIJvenueA', $created['schedules'][0]['google_place_id']);
        $this->assertNull($created['schedules'][1]['google_place_id']);
        $this->getJson('/api/v1/me/events')->assertOk()
            ->assertJsonPath('data.0.schedules.0.google_place_id', 'ChIJvenueA');

        $this->patchJson($event, [
            'version' => 1,
            'schedules' => [[...$first, 'capacity' => 18], $second],
        ])->assertOk()->assertJsonPath('data.schedules.0.google_place_id', 'ChIJvenueA');

        $this->patchJson($event, [
            'version' => 2,
            'schedules' => [[...$first, 'location' => 'Nhà văn hóa'], $second],
        ])->assertOk()->assertJsonPath('data.schedules.0.google_place_id', null);

        $this->multipart($event, [
            '_method' => 'PATCH',
            'version' => '3',
            'schedules' => [[...$first, 'location' => 'Nhà văn hóa', 'google_place_id' => 'ChIJvenueB'], $second],
        ])->assertOk()->assertJsonPath('data.schedules.0.google_place_id', 'ChIJvenueB');

        $this->patchJson($event, [
            'version' => 4,
            'schedules' => [[...$first, 'location' => 'Nhà văn hóa', 'google_place_id' => null], $second],
        ])->assertOk()->assertJsonPath('data.schedules.0.google_place_id', null);

        $this->assertDatabaseHas('schedules', [
            'id' => $first['id'],
            'location' => 'Nhà văn hóa',
            'google_place_id' => null,
        ]);
    }

    public function test_google_place_id_validation_is_the_same_for_json_and_multipart(): void
    {
        $this->authenticate();

        foreach (['', ' ChIJvenueA', "ChIJ\nvenueA", 42, str_repeat('A', 513)] as $value) {
            $payload = $this->eventPayload([$this->schedule('01-01-2031', ['google_place_id' => $value])]);
            $this->postJson(self::EVENTS, $payload)->assertUnprocessable()
                ->assertJsonValidationErrors('schedules.0.google_place_id');
            $this->multipart(self::EVENTS, $payload)->assertUnprocessable()
                ->assertJsonValidationErrors('schedules.0.google_place_id');
        }

        $this->assertDatabaseCount('events', 0);
    }

    public function test_update_checks_payload_and_ownership_before_conflicts(): void
    {
        $data = $this->eventPayload([$this->schedule('01-01-2031')]);
        $this->postJson(self::EVENTS, $data)->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->patchJson(self::EVENTS.'/1', ['version' => 1, 'title' => 'Tiêu đề mới'])->assertUnauthorized();
        $this->multipart(self::EVENTS.'/1', ['_method' => 'PATCH', 'image' => $this->image()])->assertUnauthorized();

        $this->authenticate();
        $created = $this->postJson(self::EVENTS, $data)->assertCreated();
        $event = self::EVENTS.'/'.$created->json('data.id');
        $this->authenticate();

        $this->patchJson($event, ['version' => 99, 'title' => 'Tiêu đề khác'])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
        $this->multipart($event, ['version' => '1', 'image' => $this->image()])
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
        $this->multipart($event, ['_method' => 'PATCH', 'version' => '1', 'image' => $this->image()])
            ->assertForbidden();

        $this->patchJson(self::EVENTS.'/123456', ['version' => 1, 'title' => 'Tiêu đề mới'])
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->patchJson(self::EVENTS.'/123456', ['version' => 1, 'schedules' => []])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('schedules');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_stale_versions_take_precedence_over_removed_schedules_and_cancelled_events(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031'), $this->schedule('02-01-2031')]);
        $eventId = $created['id'];
        $event = self::EVENTS.'/'.$eventId;
        $originalSchedules = array_map($this->scheduleInput(...), $created['schedules']);

        $this->patchJson($event, ['version' => 1, 'schedules' => [$originalSchedules[1]]])
            ->assertOk()->assertJsonPath('data.version', 2);
        $this->assertDatabaseMissing('schedules', ['id' => $originalSchedules[0]['id']]);

        $this->patchJson($event, ['version' => 1, 'schedules' => $originalSchedules])
            ->assertConflict()->assertJsonPath('code', 'EVENT_VERSION_CONFLICT');
        $this->patchJson($event, ['version' => 2, 'schedules' => $originalSchedules])
            ->assertUnprocessable()->assertJsonValidationErrors('schedules.0.id');

        DB::table('events')->where('id', $eventId)->update(['cancelled_at' => now('UTC'), 'version' => 3]);

        $this->patchJson($event, ['version' => 2, 'title' => 'Tiêu đề khác'])
            ->assertConflict()->assertJsonPath('code', 'EVENT_VERSION_CONFLICT');
        $this->patchJson($event, ['version' => 3, 'title' => 'Tiêu đề khác'])
            ->assertConflict()->assertJsonPath('code', 'EVENT_CANCELLED');
        $this->assertDatabaseHas('events', ['id' => $eventId, 'title' => $created['title'], 'version' => 3]);
    }

    public function test_schedule_updates_preserve_registrations_and_enforce_active_capacity(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031'), $this->schedule('03-01-2031')]);
        $event = self::EVENTS.'/'.$created['id'];
        [$first, $second] = array_map($this->scheduleInput(...), $created['schedules']);
        $firstId = $first['id'];
        $activeOne = $this->registration($firstId);
        $activeTwo = $this->registration($firstId);
        $cancelled = $this->registration($firstId, cancelled: true);
        $updatedSchedule = [
            ...$first,
            'date' => '02-01-2031',
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'location' => 'Phòng B',
            'capacity' => 2,
        ];

        $this->patchJson($event, [
            'version' => 1,
            'title' => 'Tiêu đề không được áp dụng',
            'schedules' => [[...$updatedSchedule, 'capacity' => 1], $second],
        ])->assertConflict()->assertJsonPath('code', 'CAPACITY_BELOW_ACTIVE_REGISTRATIONS');
        $this->patchJson($event, ['version' => 1, 'schedules' => [$second]])
            ->assertConflict()->assertJsonPath('code', 'SCHEDULE_HAS_ACTIVE_REGISTRATIONS');

        $this->assertDatabaseHas('events', ['id' => $created['id'], 'title' => $created['title'], 'version' => 1]);
        $this->assertDatabaseHas('schedules', ['id' => $firstId, 'date' => '2031-01-01', 'capacity' => $first['capacity']]);

        $this->patchJson($event, ['version' => 1, 'schedules' => [$updatedSchedule, $second]])
            ->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.0.id', $firstId)
            ->assertJsonPath('data.schedules.0.date', '02-01-2031')
            ->assertJsonPath('data.schedules.0.start_time', '10:00:00')
            ->assertJsonPath('data.schedules.0.location', 'Phòng B')
            ->assertJsonPath('data.schedules.0.registered_count', 2)
            ->assertJsonPath('data.schedules.0.remaining_slots', 0)
            ->assertJsonPath('data.schedules.0.status', 'dong_dang_ky');

        foreach ([$activeOne, $activeTwo, $cancelled] as $registration) {
            $this->assertDatabaseHas('registrations', ['id' => $registration, 'schedule_id' => $firstId]);
        }

        $this->patchJson($event, ['version' => 2, 'schedules' => [[...$updatedSchedule, 'capacity' => 3], $second]])
            ->assertOk()
            ->assertJsonPath('data.schedules.0.status', 'mo_dang_ky');
    }

    public function test_update_rejects_duplicate_ids_foreign_ids_and_duplicate_dates(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031'), $this->schedule('02-01-2031')]);
        $other = $this->createEvent([$this->schedule('03-01-2031')]);
        $event = self::EVENTS.'/'.$created['id'];
        [$first, $second] = array_map($this->scheduleInput(...), $created['schedules']);
        $foreign = $this->scheduleInput($other['schedules'][0]);

        foreach ([
            [[$first, [...$second, 'id' => $first['id']]], 'schedules.1.id'],
            [[$first, $foreign], 'schedules.1.id'],
            [[$first, [...$second, 'date' => $first['date']]], 'schedules.1.date'],
        ] as [$schedules, $field]) {
            $this->patchJson($event, ['version' => 1, 'schedules' => $schedules])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->assertDatabaseHas('events', ['id' => $created['id'], 'version' => 1]);
        $this->assertDatabaseHas('schedules', ['id' => $second['id'], 'date' => '2031-01-02']);
        $this->assertDatabaseHas('schedules', ['id' => $foreign['id'], 'event_id' => $other['id']]);
    }

    public function test_locked_schedules_are_read_only_while_a_full_future_schedule_allows_updates(): void
    {
        $this->authenticate();
        $created = $this->createEvent([
            $this->schedule('01-01-2031', ['google_place_id' => 'ChIJlockedVenue']),
            $this->schedule('02-01-2031'),
            $this->schedule('03-01-2031', ['capacity' => 1]),
        ]);
        $event = self::EVENTS.'/'.$created['id'];
        [$finished, $running, $future] = array_map($this->scheduleInput(...), $created['schedules']);
        $this->registration($future['id']);
        $this->travelTo(Carbon::parse('2031-01-02 09:00:00', BusinessClock::TIMEZONE));

        $this->getJson($event)->assertOk()
            ->assertJsonPath('data.status', 'dong_dang_ky')
            ->assertJsonPath('data.can_edit', true);
        $this->patchJson($event, ['version' => 1, 'schedules' => [$finished, $future]])
            ->assertConflict()->assertJsonPath('code', 'SCHEDULE_NOT_EDITABLE');
        $this->patchJson($event, [
            'version' => 1,
            'schedules' => [[...$finished, 'location' => 'Phòng khác'], $running, $future],
        ])->assertConflict()->assertJsonPath('code', 'SCHEDULE_NOT_EDITABLE');
        $this->patchJson($event, [
            'version' => 1,
            'schedules' => [[...$finished, 'google_place_id' => null], $running, $future],
        ])->assertConflict()->assertJsonPath('code', 'SCHEDULE_NOT_EDITABLE');

        $this->patchJson($event, [
            'version' => 1,
            'description' => 'Mô tả đã cập nhật',
            'schedules' => [$finished, $running, [...$future, 'capacity' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.description', 'Mô tả đã cập nhật')
            ->assertJsonPath('data.schedules.0.status', 'da_ket_thuc')
            ->assertJsonPath('data.schedules.0.google_place_id', 'ChIJlockedVenue')
            ->assertJsonPath('data.schedules.1.status', 'dang_dien_ra')
            ->assertJsonPath('data.schedules.2.status', 'mo_dang_ky');
    }

    public function test_update_is_locked_at_the_exact_start_of_the_only_remaining_schedule(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031')]);
        $event = self::EVENTS.'/'.$created['id'];
        $body = ['title' => $created['title']];

        $this->travelTo(Carbon::parse('2031-01-01 08:59:59', BusinessClock::TIMEZONE));
        $this->patchJson($event, ['version' => 1, ...$body])->assertOk()->assertJsonPath('data.version', 2);

        $this->travelTo(Carbon::parse('2031-01-01 09:00:00', BusinessClock::TIMEZONE));
        $this->patchJson($event, ['version' => 2, ...$body])->assertConflict()->assertJsonPath('code', 'EVENT_LOCKED');
        $this->getJson($event)->assertOk()->assertJsonPath('data.can_edit', false);

        $this->travelTo(Carbon::parse('2031-01-01 10:00:00', BusinessClock::TIMEZONE));
        $this->patchJson($event, ['version' => 2, ...$body])->assertConflict()->assertJsonPath('code', 'EVENT_LOCKED');
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'version' => 2]);
    }

    public function test_an_omitted_schedule_with_only_cancelled_registrations_can_be_replaced_on_the_same_date(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031'), $this->schedule('02-01-2031')]);
        [$removed, $kept] = array_map($this->scheduleInput(...), $created['schedules']);
        $cancelled = $this->registration($removed['id'], cancelled: true);

        $response = $this->patchJson(self::EVENTS.'/'.$created['id'], [
            'version' => 1,
            'schedules' => [$this->schedule($removed['date'], ['location' => 'Phòng mới']), $kept],
        ])->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.0.date', $removed['date'])
            ->assertJsonPath('data.schedules.0.location', 'Phòng mới')
            ->assertJsonPath('data.schedules.1.id', $kept['id']);

        $this->assertNotSame($removed['id'], $response->json('data.schedules.0.id'));
        $this->assertDatabaseMissing('schedules', ['id' => $removed['id']]);
        $this->assertDatabaseMissing('registrations', ['id' => $cancelled]);
        $this->assertDatabaseCount('schedules', 2);
    }

    public function test_schedule_dates_can_be_swapped_without_losing_existing_ids_or_registrations(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031'), $this->schedule('02-01-2031')]);
        [$first, $second] = array_map($this->scheduleInput(...), $created['schedules']);
        $registration = $this->registration($first['id']);

        $this->patchJson(self::EVENTS.'/'.$created['id'], [
            'version' => 1,
            'schedules' => [[...$first, 'date' => $second['date']], [...$second, 'date' => $first['date']]],
        ])->assertOk()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.schedules.0.id', $second['id'])
            ->assertJsonPath('data.schedules.0.date', $first['date'])
            ->assertJsonPath('data.schedules.1.id', $first['id'])
            ->assertJsonPath('data.schedules.1.date', $second['date']);

        $this->assertDatabaseHas('registrations', ['id' => $registration, 'schedule_id' => $first['id']]);
        $this->assertSame([[$first['id'], '2031-01-02'], [$second['id'], '2031-01-01']], $this->storedDates($created['id']));
    }

    public function test_schedule_and_cover_changes_are_rolled_back_if_a_schedule_write_fails(): void
    {
        $this->authenticate();
        $created = $this->multipart(self::EVENTS, [
            ...$this->eventPayload([$this->schedule('01-01-2031'), $this->schedule('02-01-2031')]),
            'image' => $this->image(),
        ])->assertCreated()->json('data');
        $eventId = $created['id'];
        [$first, $second] = array_map($this->scheduleInput(...), $created['schedules']);
        $oldPath = DB::table('events')->where('id', $eventId)->value('image_url');
        $disk = Storage::disk('public');
        $disk->assertExists($oldPath);

        $scheduleWrites = 0;
        $replacementWasStored = false;
        $connection = DB::connection();
        $updateSchedules = 'update '.$connection->getQueryGrammar()->wrapTable('schedules').' ';
        $connection->beforeExecuting(function (string $query) use ($updateSchedules, &$scheduleWrites, &$replacementWasStored, $disk): void {
            if (! str_starts_with($query, $updateSchedules)) {
                return;
            }

            $scheduleWrites++;
            if ($scheduleWrites === 2) {
                $replacementWasStored = count($disk->allFiles()) === 2;

                throw new RuntimeException('Lỗi mô phỏng giữa hai lần ghi lịch.');
            }
        });

        $this->multipart(self::EVENTS.'/'.$eventId, [
            'version' => '1',
            'title' => 'Tiêu đề không được áp dụng',
            'schedules' => [[...$first, 'date' => $second['date']], [...$second, 'date' => $first['date']]],
            'image' => $this->image(),
        ])->assertInternalServerError()->assertJsonPath('code', 'INTERNAL_ERROR');

        $this->assertSame(2, $scheduleWrites);
        $this->assertTrue($replacementWasStored);
        $this->assertSame([$oldPath], $disk->allFiles());
        $this->assertDatabaseHas('events', ['id' => $eventId, 'title' => $created['title'], 'version' => 1, 'image_url' => $oldPath]);
        $this->assertSame([[$first['id'], '2031-01-01'], [$second['id'], '2031-01-02']], $this->storedDates($eventId));
    }

    public function test_cover_upload_keep_replace_and_remove_persists_public_urls(): void
    {
        $this->authenticate();
        $disk = Storage::disk('public');
        $created = $this->multipart(self::EVENTS, [
            ...$this->eventPayload([$this->schedule('01-01-2031')]),
            'image' => $this->image(),
        ])->assertCreated()->json('data');
        $event = self::EVENTS.'/'.$created['id'];
        $first = DB::table('events')->where('id', $created['id'])->value('image_url');
        $this->assertSame($disk->url($first), $created['image_url']);
        $disk->assertExists($first);

        $this->multipart($event, ['version' => '1', 'title' => 'Tiêu đề mới', 'remove_image' => '0'])
            ->assertOk()
            ->assertJsonPath('data.image_url', $created['image_url'])
            ->assertJsonPath('data.version', 2);
        $replacement = $this->multipart($event, [
            '_method' => 'PATCH',
            'version' => '2',
            'image' => $this->image(),
        ])->assertOk()->assertJsonPath('data.version', 3);
        $second = DB::table('events')->where('id', $created['id'])->value('image_url');
        $this->assertNotSame($first, $second);
        $replacement->assertJsonPath('data.image_url', $disk->url($second));
        $disk->assertExists($second);
        $disk->assertMissing($first);

        $this->patchJson($event, ['version' => 3, 'remove_image' => true])
            ->assertOk()->assertJsonPath('data.image_url', null)->assertJsonPath('data.version', 4);
        $disk->assertMissing($second);
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'image_url' => null, 'version' => 4]);
    }

    public function test_update_rejects_malformed_payloads_and_conflicting_or_invalid_images(): void
    {
        $this->authenticate();
        $created = $this->createEvent([$this->schedule('01-01-2031')]);
        $event = self::EVENTS.'/'.$created['id'];
        $schedule = $this->scheduleInput($created['schedules'][0]);

        foreach ([null, [], (object) ['0' => $schedule], ['wrong element']] as $schedules) {
            $this->patchJson($event, ['version' => 1, 'schedules' => $schedules])->assertUnprocessable();
        }
        $this->patchJson($event, ['version' => 1])->assertUnprocessable();
        $this->patchJson($event, ['version' => 1, 'schedules' => [[...$schedule, 'user_id' => 12]]])->assertUnprocessable();
        $this->patchJson($event, ['version' => 1, 'remove_image' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('remove_image');
        $this->multipart($event, ['version' => '1', 'schedules' => '{invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('schedules');
        $this->multipart($event, ['version' => '1', 'schedules' => json_encode((object) ['0' => $schedule], JSON_THROW_ON_ERROR)])
            ->assertUnprocessable()->assertJsonValidationErrors('schedules');
        $this->multipart($event, ['_method' => 'PATCH', 'status' => 'da_huy'])->assertUnprocessable();
        $this->multipart($event, ['version' => '1', 'remove_image' => '1', 'image' => $this->image()])
            ->assertUnprocessable()->assertJsonValidationErrors('image');

        $text = UploadedFile::fake()->createWithContent('false.jpg', 'Đây là văn bản.');
        $forged = new UploadedFile($text->getPathname(), 'false.jpg', 'image/jpeg', null, true);
        $this->multipart($event, ['version' => '1', 'image' => $forged])
            ->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseHas('events', ['id' => $created['id'], 'image_url' => null, 'version' => 1]);
    }

    private function authenticate(): User
    {
        $user = User::factory()->create();
        $this->app['auth']->forgetGuards();
        $this->withToken($user->createToken('test', ['*'], now()->addDays(30))->plainTextToken);

        return $user;
    }

    private function createEvent(array $schedules): array
    {
        return $this->postJson(self::EVENTS, $this->eventPayload($schedules))->assertCreated()->json('data');
    }

    private function eventPayload(array $schedules): array
    {
        return ['title' => 'Sự kiện thử nghiệm', 'description' => 'Mô tả sự kiện', 'schedules' => $schedules];
    }

    private function schedule(string $date, array $overrides = []): array
    {
        return [
            'date' => $date,
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'location' => 'Phòng A',
            'capacity' => 10,
            ...$overrides,
        ];
    }

    private function scheduleInput(array $schedule): array
    {
        return Arr::only($schedule, ['id', 'date', 'start_time', 'end_time', 'location', 'capacity']);
    }

    private function registration(int $scheduleId, bool $cancelled = false): int
    {
        return DB::table('registrations')->insertGetId([
            'schedule_id' => $scheduleId,
            'user_id' => User::factory()->create()->id,
            'registered_at' => now('UTC'),
            'cancelled_at' => $cancelled ? now('UTC') : null,
        ]);
    }

    private function storedDates(int $eventId): array
    {
        return DB::table('schedules')->where('event_id', $eventId)->orderBy('id')
            ->get(['id', 'date'])->map(fn (object $row) => [$row->id, $row->date])->all();
    }

    private function multipart(string $uri, array $data): TestResponse
    {
        if (is_array($data['schedules'] ?? null)) {
            $data['schedules'] = json_encode($data['schedules'], JSON_THROW_ON_ERROR);
        }

        return $this->post($uri, $data, [
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data; boundary=eventhub',
        ]);
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cover.png', base64_decode(self::PNG, true));
    }
}

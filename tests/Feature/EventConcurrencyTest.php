<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[Group('concurrency')]
class EventConcurrencyTest extends TestCase
{
    private const TEST_NOW = '2030-12-31 16:00:00 UTC';

    private ?Event $event = null;

    private ?Schedule $schedule = null;

    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame(0, $connection->transactionLevel());
        $server = $connection->selectOne('SELECT DATABASE() AS db_name, VERSION() AS version');
        $this->assertSame('eventhub_test', $server->db_name);
        $this->assertStringNotContainsString('mariadb', strtolower($server->version));
        $this->assertTrue(version_compare($server->version, '8.0.0', '>='));
        $this->artisan('migrate')->assertSuccessful();

        // Ghi dữ liệu mẫu với autocommit để cả hai kết nối con đều đọc được.
        $this->travelTo(Carbon::parse(self::TEST_NOW));
        $owner = $this->createUser();
        $this->event = Event::query()->create([
            'creator_id' => $owner->id,
            'title' => 'Sự kiện kiểm tra đồng thời',
            'description' => 'Kiểm tra hai yêu cầu cùng thao tác.',
        ]);
        $this->schedule = $this->event->schedules()->create([
            'date' => '2031-01-01',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'location' => 'Phòng A',
            'capacity' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        try {
            $this->schedule?->registrations()->delete();
            $this->schedule?->delete();
            $this->event?->delete();

            foreach ($this->users as $user) {
                $user->tokens()->delete();
                $user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_c1_two_users_compete_for_the_last_seat(): void
    {
        $participants = [$this->createUser(), $this->createUser()];
        $tokens = array_map($this->tokenFor(...), $participants);
        $responses = $this->runRace('POST', "/api/v1/schedules/{$this->schedule->id}/registration", $tokens);

        $statuses = array_column($responses, 'status');
        $this->assertEqualsCanonicalizing([201, 409], $statuses);
        $winner = array_search(201, $statuses, true);
        $this->assertSame('SCHEDULE_FULL', $responses[1 - $winner]['body']['code']);

        $registrations = $this->schedule->registrations()->get();
        $this->assertCount(1, $registrations);
        $registration = $registrations->first();
        $this->assertSame($participants[$winner]->id, $registration->user_id);
        $this->assertSame($registration->id, $responses[$winner]['body']['data']['id']);
        $this->assertNull($registration->cancelled_at);
        $this->assertSame(1, $this->event->fresh()->version);
    }

    public function test_c2_two_requests_from_the_same_user_share_one_registration(): void
    {
        $participant = $this->createUser();
        $token = $this->tokenFor($participant);
        $responses = $this->runRace('POST', "/api/v1/schedules/{$this->schedule->id}/registration", [$token, $token]);

        $statuses = array_column($responses, 'status');
        $this->assertEqualsCanonicalizing([201, 200], $statuses);
        $this->assertSame($responses[0]['body']['data'], $responses[1]['body']['data']);

        $winner = array_search(201, $statuses, true);
        $created = $responses[$winner]['body']['data'];
        $registrations = $this->schedule->registrations()->get();
        $this->assertCount(1, $registrations);
        $registration = $registrations->first();
        $this->assertSame($participant->id, $registration->user_id);
        $this->assertSame($created['id'], $registration->id);
        $this->assertNull($registration->cancelled_at);
        $this->assertSame($this->workerTime($winner)->toDateTimeString(), $registration->registered_at->utc()->toDateTimeString());
        $this->assertSame(1, $this->event->fresh()->version);
    }

    public function test_c3_two_updates_with_the_same_version_save_only_one_title(): void
    {
        $token = $this->tokenFor($this->event->creator);
        $payloads = [
            ['version' => 1, 'title' => 'Cập nhật sự kiện từ biểu mẫu A'],
            ['version' => 1, 'title' => 'Cập nhật sự kiện từ biểu mẫu B'],
        ];
        $responses = $this->runRace('PATCH', "/api/v1/events/{$this->event->id}", [$token, $token], $payloads);

        $statuses = array_column($responses, 'status');
        $this->assertEqualsCanonicalizing([200, 409], $statuses);
        $winner = array_search(200, $statuses, true);
        $this->assertSame('EVENT_VERSION_CONFLICT', $responses[1 - $winner]['body']['code']);
        $this->assertSame(2, $responses[$winner]['body']['data']['version']);
        $this->assertSame($payloads[$winner]['title'], $responses[$winner]['body']['data']['title']);
        $this->assertDatabaseHas('events', [
            'id' => $this->event->id,
            'title' => $payloads[$winner]['title'],
            'version' => 2,
        ]);
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $this->users[] = $user;

        return $user;
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('concurrency-test', ['*'], now()->addDays(30))->plainTextToken;
    }

    private function workerTime(int $worker): Carbon
    {
        // Hai tiến trình dùng hai giây khác nhau để phát hiện nếu yêu cầu lặp ghi đè registered_at.
        return Carbon::parse(self::TEST_NOW)->addSeconds($worker);
    }

    private function runRace(string $method, string $path, array $tokens, array $payloads = []): array
    {
        $configuration = DB::connection()->getConfig();
        $configuration['url'] = null;
        $processes = [];
        $streams = [];

        try {
            foreach ($tokens as $i => $token) {
                $streams[$i] = new InputStream;
                $streams[$i]->write(json_encode([
                    'connection' => $configuration,
                    'method' => $method,
                    'path' => $path,
                    'token' => $token,
                    'payload' => $payloads[$i] ?? null,
                    'now' => $this->workerTime($i)->toIso8601String(),
                ], JSON_THROW_ON_ERROR)."\n");
                $processes[$i] = new Process(
                    [PHP_BINARY, base_path('tests/Fixtures/EventConcurrencyWorker.php')],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                    $streams[$i],
                    30,
                );
                $processes[$i]->start();
            }

            foreach ($processes as $process) {
                $output = '';
                $ready = $process->waitUntil(function (string $type, string $chunk) use (&$output): bool {
                    if ($type === Process::OUT) {
                        $output .= $chunk;
                    }

                    return str_contains(str_replace("\r\n", "\n", $output), "ready\n");
                });
                $this->assertTrue($ready, 'A worker finished before reaching the event lock.');
            }

            // Chỉ cho tiến trình lấy khóa khi cả hai yêu cầu đã đến ngay trước câu lệnh khóa sự kiện.
            foreach ($streams as $i => $stream) {
                $stream->write("start\n");
                $stream->close();
                $processes[$i]->isRunning();
            }

            $responses = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), 'An event worker failed.');
                [, $result] = explode("ready\n", str_replace("\r\n", "\n", $process->getOutput()), 2);
                $responses[] = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
            }

            $parentConnection = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
            $this->assertCount(3, array_unique([$parentConnection, ...array_column($responses, 'connection_id')]));

            return $responses;
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
        }
    }
}

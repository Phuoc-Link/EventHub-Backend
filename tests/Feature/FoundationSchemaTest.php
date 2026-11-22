<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FoundationSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $server = DB::selectOne('SELECT DATABASE() AS db_name, VERSION() AS version, @@version_comment AS product,
            @@session.default_storage_engine AS engine, @@session.sql_mode AS sql_mode,
            @@session.time_zone AS time_zone, @@session.transaction_isolation AS isolation_level');

        $this->assertSame('eventhub_test', $server->db_name);
        $this->assertStringNotContainsString('mariadb', strtolower($server->version.' '.$server->product));
        $this->assertTrue(version_compare($server->version, '8.0.0', '>='));
        $this->assertSame('InnoDB', $server->engine);
        $this->assertStringContainsString('STRICT_TRANS_TABLES', $server->sql_mode);
        $this->assertSame('+00:00', $server->time_zone);
        $this->assertSame('REPEATABLE-READ', $server->isolation_level);
    }

    public function test_the_foundation_schema_accepts_data_for_a_schedule_registration(): void
    {
        $this->seed();
        $this->seed();

        $owner = DB::table('users')->where('email', 'owner@eventhub.test')->first();
        $participantId = DB::table('users')->where('email', 'user1@eventhub.test')->value('id');

        $this->assertDatabaseCount('users', 3);
        $this->assertSame('user', $owner->role);
        $this->assertTrue(Hash::check('password123', $owner->password));

        $eventId = DB::table('events')->insertGetId([
            'creator_id' => $owner->id,
            'title' => 'Sự kiện mẫu',
            'description' => 'Kiểm tra lược đồ nền tảng.',
        ]);
        $scheduleId = DB::table('schedules')->insertGetId([
            'event_id' => $eventId,
            'date' => '2030-01-02',
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'location' => 'Phòng A',
            'capacity' => 10,
        ]);
        DB::table('registrations')->insert([
            'user_id' => $participantId,
            'schedule_id' => $scheduleId,
            'registered_at' => '2030-01-01 03:00:00',
        ]);

        $this->assertDatabaseHas('events', ['id' => $eventId, 'version' => 1, 'cancelled_at' => null]);
        $this->assertDatabaseHas('registrations', [
            'user_id' => $participantId,
            'schedule_id' => $scheduleId,
            'cancelled_at' => null,
        ]);
        $this->assertTrue(Schema::hasIndex('users', ['email'], 'unique'));
        $this->assertTrue(Schema::hasIndex('schedules', ['event_id', 'date'], 'unique'));
        $this->assertTrue(Schema::hasIndex('registrations', ['user_id', 'schedule_id'], 'unique'));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[Group('concurrency')]
class ConcurrentRegistrationTest extends TestCase
{
    public function test_registering_the_same_email_concurrently_returns_one_created_and_one_validation_error(): void
    {
        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame(0, $connection->transactionLevel());
        $server = $connection->selectOne('SELECT DATABASE() AS db_name, VERSION() AS version');
        $this->assertSame('eventhub_test', $server->db_name);
        $this->assertStringNotContainsString('mariadb', strtolower($server->version));
        $this->assertTrue(version_compare($server->version, '8.0.0', '>='));

        $this->artisan('migrate')->assertSuccessful();

        $email = 'race-'.Str::uuid().'@example.test';
        $configuration = $connection->getConfig();
        $configuration['url'] = null;
        $input = json_encode(['connection' => $configuration, 'email' => $email], JSON_THROW_ON_ERROR)."\n";
        $processes = [];
        $streams = [];

        try {
            for ($i = 0; $i < 2; $i++) {
                $streams[$i] = new InputStream;
                $streams[$i]->write($input);
                $processes[$i] = new Process(
                    [PHP_BINARY, base_path('tests/Fixtures/ConcurrentRegistrationWorker.php')],
                    base_path(),
                    ['APP_ENV' => 'testing', 'BCRYPT_ROUNDS' => '4'],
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
                $this->assertTrue($ready, 'A registration worker exited before reaching INSERT.');
            }

            // Both requests have passed validation. Release them at the INSERT boundary.
            foreach ($streams as $i => $stream) {
                $stream->write("insert\n");
                $stream->close();
                $processes[$i]->isRunning();
            }

            $responses = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), 'A registration worker failed.');
                [, $result] = explode("ready\n", str_replace("\r\n", "\n", $process->getOutput()), 2);
                $responses[] = json_decode($result, true, flags: JSON_THROW_ON_ERROR);
            }

            usort($responses, fn (array $first, array $second): int => $first['status'] <=> $second['status']);
            $this->assertSame([201, 422], array_column($responses, 'status'));
            $this->assertSame($email, $responses[0]['body']['data']['email']);
            $this->assertSame('VALIDATION_FAILED', $responses[1]['body']['code']);
            $this->assertNotEmpty($responses[1]['body']['errors']['email']);
            $this->assertSame(1, $connection->table('users')->where('email', $email)->count());
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
            $connection->table('users')->where('email', $email)->delete();
        }
    }
}

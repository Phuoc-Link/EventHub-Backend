<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Truyền thông tin kết nối và token qua đầu vào chuẩn của tiến trình.
$fixture = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$configuration = $fixture['connection'];
if ($configuration['driver'] !== 'mysql' || $configuration['database'] !== 'eventhub_test') {
    throw new RuntimeException('The event worker requires the MySQL test database.');
}

$basePath = dirname(__DIR__, 2);
require $basePath.'/vendor/autoload.php';
$app = require $basePath.'/bootstrap/app.php';
$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($configuration): void {
    $app['config']->set([
        'database.default' => 'mysql',
        'database.connections.mysql' => $configuration,
        'cache.default' => 'array',
    ]);
});
$app->make(ConsoleKernel::class)->bootstrap();
$connection = $app['db']->connection();
$server = $connection->selectOne('SELECT DATABASE() AS db_name, VERSION() AS version, CONNECTION_ID() AS connection_id');
if ($server->db_name !== 'eventhub_test' || str_contains(strtolower($server->version), 'mariadb')
    || version_compare($server->version, '8.0.0', '<')) {
    throw new RuntimeException('The event worker requires MySQL 8.0+ on eventhub_test.');
}

Carbon::setTestNow(Carbon::parse($fixture['now']));
$eventTable = $connection->getQueryGrammar()->wrapTable('events');
$released = false;
$connection->beforeExecuting(function (string $query) use ($connection, $eventTable, &$released): void {
    if ($released || ! str_contains($query, ' from '.$eventTable.' ') || ! str_ends_with($query, ' for update')) {
        return;
    }

    if ($connection->transactionLevel() < 1) {
        throw new RuntimeException('The event lock must run inside a transaction.');
    }

    // Dừng ngay trước SELECT ... FOR UPDATE. Sau khi được thả, MySQL quyết định yêu cầu nào lấy khóa trước.
    fwrite(STDOUT, "ready\n");
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'start') {
        throw new RuntimeException('The event worker was not released.');
    }

    $released = true;
});

$request = Request::create($fixture['path'], $fixture['method'], server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$fixture['token'],
    'REMOTE_ADDR' => '127.0.0.1',
], content: isset($fixture['payload']) ? json_encode($fixture['payload'], JSON_THROW_ON_ERROR) : null);

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR),
    'connection_id' => (int) $server->connection_id,
], JSON_THROW_ON_ERROR)."\n";

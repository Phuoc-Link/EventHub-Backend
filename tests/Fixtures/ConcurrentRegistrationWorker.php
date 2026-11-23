<?php

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;

// Mỗi tiến trình nhận cấu hình CSDL kiểm thử từ bộ test qua đầu vào chuẩn.
$fixture = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
$configuration = $fixture['connection'];
if ($configuration['driver'] !== 'mysql' || $configuration['database'] !== 'eventhub_test') {
    throw new RuntimeException('The registration worker requires the MySQL test database.');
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
$server = $connection->selectOne('SELECT DATABASE() AS db_name, VERSION() AS version');
if ($server->db_name !== 'eventhub_test' || str_contains(strtolower($server->version), 'mariadb')
    || version_compare($server->version, '8.0.0', '<')) {
    throw new RuntimeException('The registration worker requires MySQL 8.0+ on eventhub_test.');
}

// Dừng ngay trước INSERT để cả hai request kịp vượt qua bước kiểm tra email trùng.
$insert = 'insert into '.$connection->getQueryGrammar()->wrapTable('users').' ';
$connection->beforeExecuting(function (string $query) use ($insert): void {
    if (str_starts_with($query, $insert)) {
        fwrite(STDOUT, "ready\n");
        fflush(STDOUT);

        if (trim((string) fgets(STDIN)) !== 'insert') {
            throw new RuntimeException('The registration worker was not released.');
        }
    }
});

$request = Request::create('/api/v1/register', 'POST', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'REMOTE_ADDR' => '127.0.0.1',
], content: json_encode([
    'full_name' => 'Nguyễn An',
    'email' => $fixture['email'],
    'password' => 'test-password-123',
    'password_confirmation' => 'test-password-123',
], JSON_THROW_ON_ERROR));

$kernel = $app->make(HttpKernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR),
], JSON_THROW_ON_ERROR)."\n";

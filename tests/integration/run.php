<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use Predis\Client as Redis;

require __DIR__ . '/../../vendor/autoload.php';

$run = static function (string $command): void {
    passthru($command, $status);
    if ($status !== 0) {
        throw new RuntimeException("Failed ($status): $command");
    }
};

$address = static function (string $compose, string $service, int $port): string {
    $address = exec("$compose port $service $port", $output, $status);
    if ($status !== 0 || !preg_match('/^127\.0\.0\.1:\d+$/D', $address)) {
        throw new RuntimeException("No loopback port for $service");
    }
    return $address;
};

$waitForServices = static function (string $osrm, string $redis): void {
    $http = new Client(['timeout' => 1, 'proxy' => '']);
    $deadline = time() + 45;
    do {
        try {
            $body = $http->get("$osrm/nearest/v1/driving/1.002,1.001")->getBody();
            $cache = new Redis($redis . '?timeout=1&read_write_timeout=1');
            if ((json_decode((string) $body)->code ?? null) === 'Ok' && (string) $cache->ping() === 'PONG') {
                return;
            }
        } catch (GuzzleHttp\Exception\GuzzleException | Predis\Connection\ConnectionException $error) {
            // Docker can publish the ports before preprocessing finishes.
        }
        usleep(250000);
    } while (time() < $deadline);
    throw new RuntimeException('Services did not become ready.', previous: $error ?? null);
};

$checksum = 'ad32f0af1d9140c9f139be82b479ee4e8b13c23f999702d853a06efdda6d86b8';
if (hash_file('sha256', __DIR__ . '/roads.osm') !== $checksum) {
    throw new RuntimeException('Unexpected roads.osm checksum; verify LF checkout.');
}

$project = 'phposrm-' . bin2hex(random_bytes(6));
$compose = "docker compose -p $project -f tests/integration/compose.yaml";
echo "Cleanup: $compose down -v\n";
try {
    $run("$compose up -d");
    $osrm = 'http://' . $address($compose, 'osrm', 5000);
    $redis = 'redis://' . $address($compose, 'redis', 6379);
    $waitForServices($osrm, $redis);
    putenv("OSRM_TEST_URL=$osrm");
    putenv("OSRM_TEST_REDIS=$redis");
    putenv('NO_PROXY=127.0.0.1');
    $run(escapeshellarg(PHP_BINARY) . ' vendor/bin/phpunit --bootstrap vendor/autoload.php tests');
} catch (Throwable $failure) {
    passthru("$compose logs --tail 30");
    throw $failure;
} finally {
    $run("$compose down -v");
}

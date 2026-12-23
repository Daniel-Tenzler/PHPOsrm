<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use PhpOsrm\ClientFactory;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\ResponseFormat;
use Predis\Client as Redis;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/bootstrap.php';

$url = getenv('OSRM_REDIS_URL');
$pool = $url
    ? new RedisAdapter(new Redis($url), 'demo' . bin2hex(random_bytes(6)))
    : new ArrayAdapter();
$count = 0;
$stack = HandlerStack::create();
$stack->push(Middleware::tap(static function () use (&$count): void {
    ++$count;
}));
$client = ClientFactory::create(
    getenv('OSRM_BASE_URL') ?: 'http://localhost:5000',
    httpClient: new Client(['handler' => $stack, 'timeout' => 15]),
    cache: new Psr16Cache($pool),
    cacheTtl: 60,
    serviceTtls: ['tile' => 120],
    datasetRevision: getenv('OSRM_DATASET_REVISION') ?: 'berlin-demo',
);

foreach ([ResponseFormat::Json, ResponseFormat::FlatBuffers] as $format) {
    $request = new RouteRequest(berlin(), responseFormat: $format);
    if ($client->route($request) != $client->route($request)) {
        throw new RuntimeException('Route mismatch.');
    }
}
$tile = new TileRequest(4400, 2686, 13);
if ($client->tile($tile)->body !== $client->tile($tile)->body || $count !== 3) {
    throw new RuntimeException('Unexpected tile or HTTP count.');
}
printf("%s: JSON, FlatBuffers and MVT matched; six calls, three HTTP requests.\n", $url ? 'Redis' : 'Memory');

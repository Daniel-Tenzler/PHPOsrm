<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\Authentication;
use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Exception\MalformedResponseException;
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\Exception\TransportException;
use PhpOsrm\Request\Annotation;
use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\Overview;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\TableAnnotation;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\Request\TripRequest;
use PhpOsrm\ResponseFormat;
use PhpOsrm\ValueObject\Coordinate;
use PHPUnit\Framework\TestCase;
use Predis\Client as Redis;
use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;

final class CacheTest extends TestCase
{
    private MockHandler $http;
    private Psr16Cache $cache;
    private array $points;
    private RouteRequest $route;

    protected function setUp(): void
    {
        $this->http = new MockHandler();
        $url = getenv('OSRM_TEST_REDIS');
        $pool = $url
            ? new RedisAdapter(new Redis($url), 'osrm' . bin2hex(random_bytes(8)))
            : new ArrayAdapter();
        $this->cache = new class ($pool) extends Psr16Cache {
            public array $keys = [];

            public function set($key, $value, $ttl = null): bool
            {
                $this->keys[] = $key;
                return parent::set($key, $value, $ttl);
            }
        };
        $this->points = [
            Coordinate::fromLngLat(13.4, 52.5),
            Coordinate::fromLngLat(13.41, 52.51),
            Coordinate::fromLngLat(13.42, 52.52),
        ];
        $this->route = new RouteRequest($this->points);
    }

    private function client(string $url = 'http://localhost/maps', ...$config): ClientInterface
    {
        return ClientFactory::create($url, ...$config + [
            'httpClient' => new Client(['handler' => $this->http]),
            'cache' => $this->cache,
        ]);
    }

    private function queue(string $fixture = 'route.json', int $count = 1): void
    {
        $body = file_get_contents(__DIR__ . '/fixtures/berlin/' . $fixture);
        for ($i = 0; $i < $count; ++$i) {
            $this->http->append(new Response(200, ['Set-Cookie' => 'secret-cookie'], $body));
        }
    }

    public function testAllRepresentationsShareHydrationNotObjects(): void
    {
        foreach ([ResponseFormat::Json, ResponseFormat::FlatBuffers] as $format) {
            $client = $this->client(responseFormat: $format);
            $requests = [
                'route' => $this->route,
                'table' => new TableRequest($this->points, sources: [0], destinations: [1, 2]),
                'match' => new MatchRequest([
                    ...$this->points,
                    ...array_slice($this->points, 0, $format === ResponseFormat::Json ? 1 : 2),
                ]),
                'trip' => new TripRequest(
                    $this->points,
                    roundtrip: $format !== ResponseFormat::Json,
                    source: \PhpOsrm\Request\Source::First,
                ),
                'nearest' => new NearestRequest([$this->points[0]], number: 2),
            ];
            foreach ($requests as $service => $request) {
                $this->queue($service . '.' . strtolower($format->name));
                $live = $client->$service($request);
                self::assertCount(0, $this->http);
                $hit = $client->$service($request);
                self::assertNotSame($live, $hit);
                self::assertEquals($live, $hit);
            }
        }
        $override = new RouteRequest($this->points, responseFormat: ResponseFormat::FlatBuffers);
        self::assertEquals($client->route($this->route), $this->client()->route($override));
    }

    public function testIsolationAndOrder(): void
    {
        $this->queue(count: 8);
        $client = $this->client();
        $client->route($this->route);
        $this->client('http://localhost/maps/')->route($this->route);
        $client->route(new RouteRequest(array_reverse($this->points)));
        $client->route(new RouteRequest($this->points, steps: true));
        $client->route(new RouteRequest($this->points, 'walking'));
        $this->client('http://localhost/other')->route($this->route);
        $this->client('http://other/maps')->route($this->route);
        $this->client(datasetRevision: 'next')->route($this->route);
        $this->client(cacheScope: 'tenant')->route($this->route);
        self::assertCount(0, $this->http);
        $this->queue('table.json', 2);
        foreach ([[0, 1], [1, 0]] as $indices) {
            $client->table(new TableRequest($this->points, sources: [0], destinations: $indices));
        }
        self::assertCount(0, $this->http);
    }

    public function testAuthenticationRequiresScopeAndDoesNotPersistSecrets(): void
    {
        $this->queue(count: 7);
        $auth = Authentication::query('token', 'secret-value');
        foreach ([null, ' ', 'a', 'b'] as $scope) {
            $client = $this->client(authentication: $auth, cacheScope: $scope);
            $client->route($this->route);
            $client->route($this->route);
        }
        $this->client(cacheScope: 'b')->route($this->route);
        self::assertCount(0, $this->http);
        self::assertCount(3, $this->cache->keys);
        foreach ($this->cache->keys as $key) {
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $key);
            self::assertStringNotContainsString('secret', $this->cache->get($key));
        }
    }

    public function testEscapedCredentialsNeverStored(): void
    {
        $basic = Authentication::basic('alice', 'pa:ss');
        $token = substr($basic->value, 6);
        $cases = [
            [Authentication::query('api_key', 'key/abc'), '"extra":"key\\/abc"'],
            [Authentication::header('X-Key', 'secret'), '"s\\u0065cret":true'],
            [Authentication::header('Authorization', 'bEaReR secret'), '"extra":"secr\\u0065t","extra":false'],
            [Authentication::bearer('secret'), '"extra":[{"message":"secret"}]'],
            [$basic, '"extra":"' . $token . '"'],
            [$basic, '"extra":"pa\\u003ass"'],
            [$basic, '"extra":"alice:pa:ss"'],
        ];
        foreach ($cases as [$auth, $extra]) {
            $body = '{"code":"Ok",' . $extra . '}';
            $this->http->append(new Response(200, [], $body));
            $client = $this->client(authentication: $auth, cacheScope: 'tenant');
            $client->nearest(new NearestRequest([$this->points[0]], skipWaypoints: true));
            self::assertSame([], $this->cache->keys);
        }
        $client = $this->client(authentication: $basic, cacheScope: 'tenant');
        $this->http->append(new Response(200, [], '{"code":"Ok","extra":"safe\\/escaped"}'));
        $client->nearest(new NearestRequest([$this->points[0]], skipWaypoints: true));
        self::assertCount(1, $this->cache->keys);
    }

    public function testLowPrecisionDoesNotMergeCacheKeys(): void
    {
        $old = ini_set('serialize_precision', '4');
        try {
            $client = $this->client();
            $this->queue('nearest.json', 2);
            foreach ([13.388861, 13.388862] as $lng) {
                $point = Coordinate::fromLngLat($lng, 52.517037);
                $client->nearest(new NearestRequest([$point], number: 2));
            }
            self::assertCount(2, array_unique($this->cache->keys));
        } finally {
            ini_set('serialize_precision', $old);
        }
    }

    public function testRequestMismatchNeverStored(): void
    {
        $client = $this->client();
        $origin = [$this->points[0]];
        $pair = array_slice($this->points, 0, 2);
        $table = new TableRequest($pair, sources: [1], annotations: TableAnnotation::Both, skipWaypoints: true);
        $missing = '{"code":"Ok"}';
        $matrix = '{"code":"Ok","durations":[[1,2]]}';
        $fixture = static fn($name) => file_get_contents(__DIR__ . '/fixtures/berlin/' . $name);
        $cases = [
            ['nearest', new NearestRequest($origin), $missing, '$.waypoints'],
            ['nearest', new NearestRequest($origin), '{"code":"Ok","waypoints":[]}', '$.waypoints'],
            ['nearest', new NearestRequest($origin), $fixture('nearest.json'), '$.waypoints'],
            ['table', $table, $matrix, '$.distances'],
            ['table', $table, '{"code":"Ok","distances":[[1,2]]}', '$.durations'],
            ['table', $table, '{"code":"Ok","durations":[[1]],"distances":[[2]]}', '$.durations'],
            ['table', new TableRequest($pair, skipWaypoints: true), $matrix, '$.durations'],
            ['table', new TableRequest($pair, sources: [1]), $matrix, '$.sources'],
            ['route', new RouteRequest($pair), $fixture('minimal.json'), '$.waypoints'],
            ['route', new RouteRequest($this->points, skipWaypoints: true),
                $fixture('minimal.json'), '$.routes[0].legs'],
            ['trip', new TripRequest($pair), $fixture('trip.json'), '$.waypoints'],
            ['trip', new TripRequest($this->points), $fixture('trip.json'), '$.trips'],
            ['match', new MatchRequest($pair), $fixture('match.json'), '$.tracepoints'],
        ];
        foreach ($cases as [$service, $request, $body, $path]) {
            $this->http->append(new Response(200, [], $body));
            try {
                $client->$service($request);
                self::fail('Mismatched success accepted');
            } catch (MalformedResponseException $error) {
                self::assertSame($path, $error->fieldPath);
                self::assertSame([], $this->cache->keys);
            }
        }
        $this->http->append(new Response(200, [], $missing));
        $skip = new NearestRequest($origin, skipWaypoints: true);
        self::assertNull($client->nearest($skip)->waypoints);
        self::assertNull($client->nearest($skip)->waypoints);
        self::assertCount(1, $this->cache->keys);
    }

    public function testIncompleteRequestedPathsNeverStored(): void
    {
        $client = $this->client();
        $pair = array_slice($this->points, 0, 2);
        $fixture = static fn($name) => file_get_contents(__DIR__ . '/fixtures/' . $name);
        $route = $fixture('route.json');
        $full = json_decode($fixture('berlin/full.json'));
        $full->routes[] = clone $full->routes[0];
        $full->routes[1]->legs[1] = clone $full->routes[1]->legs[1];
        $full->routes[1]->legs[1]->steps = [];
        $missingSteps = json_encode($full);
        unset($full->routes[1]->legs[1]->annotation);
        $missingAnnotation = json_encode($full);
        unset($full->routes[1]->geometry);
        $missingOverview = json_encode($full);
        $full = json_decode($fixture('berlin/full.json'));
        unset($full->routes[0]->legs[1]->annotation->speed);
        $partial = json_encode($full);
        $binary = $fixture('berlin/route.flatbuffers');
        $fb = ResponseFormat::FlatBuffers;
        $cases = [
            ['route', new RouteRequest($pair, steps: true, annotations: true, skipWaypoints: true),
                $route, '$.routes[0].legs[0].steps'],
            ['route', new RouteRequest($pair, annotations: true, skipWaypoints: true),
                $route, '$.routes[0].legs[0].annotation.distance'],
            ['route', new RouteRequest($pair, overview: Overview::Full, skipWaypoints: true),
                $route, '$.routes[1].geometry'],
            ['route', new RouteRequest($this->points, alternatives: true, overview: Overview::Simplified),
                $missingOverview, '$.routes[1].geometry'],
            ['route', new RouteRequest($this->points, alternatives: true, steps: true),
                $missingSteps, '$.routes[1].legs[1].steps'],
            ['route', new RouteRequest($this->points, alternatives: true, annotations: true),
                $missingAnnotation, '$.routes[1].legs[1].annotation'],
            ['route', new RouteRequest($this->points, annotations: [Annotation::Nodes, Annotation::Speed]),
                $partial, '$.routes[0].legs[1].annotation.speed'],
            ['route', new RouteRequest($this->points, geometries: Geometry::Polyline),
                $fixture('berlin/full.json'), '$.routes[0].geometry'],
            ['trip', new TripRequest($this->points, steps: true, responseFormat: $fb),
                $fixture('berlin/trip.flatbuffers'), '$.trips[0].legs[0].steps'],
            ['match', new MatchRequest([...$this->points, ...$pair], annotations: [Annotation::Nodes]),
                $fixture('match.json'), '$.matchings[0].legs[0].annotation'],
            ['route', new RouteRequest($this->points, annotations: true, responseFormat: $fb),
                substr_replace($binary, "\0\0", 9668, 2), '$.routes[0].legs[0].annotation'],
            ['route', new RouteRequest($this->points, overview: Overview::Full, responseFormat: $fb),
                substr_replace($binary, "\0\0", 592, 2), '$.routes[0].geometry'],
        ];
        foreach ($cases as [$service, $request, $body, $path]) {
            $this->http->append(new Response(200, [], $body));
            try {
                $client->$service($request);
                self::fail("Missing requested content accepted: $path");
            } catch (MalformedResponseException $error) {
                self::assertSame($path, $error->fieldPath);
                self::assertSame([], $this->cache->keys);
            }
        }
        $this->queue('minimal.json');
        $minimal = new RouteRequest($pair, overview: Overview::None, skipWaypoints: true);
        self::assertNull($client->route($minimal)->routes[0]->geometry);
    }

    public function testChecksumValidBinaryHitWithoutRequestedStepsIsRepaired(): void
    {
        $client = $this->client(responseFormat: ResponseFormat::FlatBuffers);
        $request = new RouteRequest($this->points, steps: true, geometries: Geometry::GeoJson);
        $this->queue('route.flatbuffers', 2);
        $live = $client->route($request);
        $key = $this->cache->keys[0];
        // Clear only the steps slot in the shared Leg vtable. Still a valid no-steps response.
        $bytes = substr($this->cache->get($key), 32);
        self::assertSame(pack('v', 8), substr($bytes, 9670, 2));
        $bad = substr_replace($bytes, "\0\0", 9670, 2);
        $decoded = new \PhpOsrm\Response\RouteResponse(new Response(200, [], $bad), ResponseFormat::FlatBuffers);
        self::assertSame([], $decoded->routes[0]->legs[0]->steps);
        self::assertTrue($this->cache->set($key, hash('sha256', $key . $bad, true) . $bad, 60));
        self::assertEquals($live, $client->route($request));
        self::assertCount(0, $this->http);
        self::assertSame($bytes, substr($this->cache->get($key), 32));
        self::assertEquals($live, $client->route($request));
        self::assertCount(3, $this->cache->keys);
    }

    public function testExpiryOverridesAndBypass(): void
    {
        $this->queue(count: 8);
        foreach ([['cache' => null], ['cacheTtl' => 0], ['serviceTtls' => ['route' => 0]]] as $config) {
            $client = $this->client(...$config);
            $client->route($this->route);
            $client->route($this->route);
        }
        self::assertSame([], $this->cache->keys);
        $client = $this->client(serviceTtls: ['route' => 1]);
        $client->route($this->route);
        $client->route($this->route);
        self::assertCount(1, $this->http);
        usleep(1100000);
        $client->route($this->route);
        self::assertCount(0, $this->http);
    }

    public function testInvalidConfiguration(): void
    {
        foreach ([['cacheTtl' => -1], ['serviceTtls' => ['tile' => -1]], ['serviceTtls' => ['typo' => 1]]] as $args) {
            try {
                $this->client(...$args);
                self::fail('Expected configuration failure.');
            } catch (ConfigurationException $exception) {
                self::assertStringContainsString('TTL', $exception->getMessage());
            }
        }
    }

    public function testFailuresNeverStored(): void
    {
        $client = $this->client();
        $this->http->append(new \GuzzleHttp\Exception\TransferException());
        try {
            $client->route($this->route);
            self::fail('Expected transport failure.');
        } catch (TransportException) {
            self::assertSame([], $this->cache->keys);
        }
        foreach ([[503, '{}'], [200, '{"code":"NoRoute"}'], [200, '{"code":"Ok","routes":[]}']] as [$status, $body]) {
            $this->http->append(new Response($status, [], $body));
            try {
                $client->route($this->route);
                self::fail('Expected response failure.');
            } catch (ResponseException) {
                self::assertSame([], $this->cache->keys);
            }
        }
    }

    public function testDecoderRejectsInvalidHitAndRawCallsBypassCache(): void
    {
        $this->queue(count: 4);
        $client = $this->client();
        $live = $client->route($this->route);
        $key = $this->cache->keys[0];
        $bad = file_get_contents(__DIR__ . '/fixtures/berlin/minimal.json');
        self::assertTrue($this->cache->set($key, hash('sha256', $key . $bad, true) . $bad, 60));
        self::assertEquals($live, $client->route($this->route));
        self::assertEquals($live, $client->route($this->route));
        $client->request('route', 'driving', $this->route->path);
        $client->request('route', 'driving', $this->route->path);
        self::assertCount(0, $this->http);
        self::assertCount(3, $this->cache->keys);
    }

    public function testTileCorruptionIsRepaired(): void
    {
        $client = $this->client();
        $tile = new TileRequest(4400, 2686, 13);
        $this->queue('tile.mvt', 2);
        $live = $client->tile($tile);
        self::assertSame($live->body, $client->tile($tile)->body);
        $key = $this->cache->keys[0];
        self::assertTrue($this->cache->set($key, substr($this->cache->get($key), 0, -1), 60));
        self::assertSame($live->body, $client->tile($tile)->body);
        self::assertCount(0, $this->http);
        self::assertSame($live->body, $client->tile($tile)->body);
    }

    public function testOutageDiagnosticsAreSanitized(): void
    {
        $this->queue(count: 2);
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willThrowException(new \RuntimeException('secret'));
        $cache->method('set')->willReturnCallback(static function () {
            static $first = true;
            if ($first) {
                $first = false;
                return false;
            }
            throw new \RuntimeException('secret');
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::exactly(4))->method('warning')->with(
            'OSRM cache failure.',
            self::callback(fn($context) => in_array($context, [
                ['service' => 'route', 'operation' => 'read'],
                ['service' => 'route', 'operation' => 'write'],
            ], true)),
        );
        $client = $this->client(cache: $cache, logger: $logger);
        self::assertEquals($client->route($this->route), $client->route($this->route));
    }
}

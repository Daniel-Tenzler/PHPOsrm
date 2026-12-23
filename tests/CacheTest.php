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
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\Exception\TransportException;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\RouteRequest;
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
        $this->points = [Coordinate::fromLngLat(13.4, 52.5), Coordinate::fromLngLat(13.41, 52.51)];
        $this->route = new RouteRequest($this->points);
    }

    private function client(string $url = 'http://localhost/maps', ...$config): ClientInterface
    {
        return ClientFactory::create($url, ...$config + [
            'httpClient' => new Client(['handler' => $this->http]),
            'cache' => $this->cache,
        ]);
    }

    private function queue(string $fixture = 'minimal.json', int $count = 1): void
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
                'table' => new TableRequest($this->points),
                'match' => new MatchRequest($this->points),
                'trip' => new TripRequest($this->points),
                'nearest' => new NearestRequest([$this->points[0]]),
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
            $client->table(new TableRequest($this->points, sources: $indices));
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
        $bad = '{"code":"Ok"}';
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

<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use PhpOsrm\ClientFactory;
use PhpOsrm\Exception\NoRouteException;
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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Predis\Client as Redis;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;

#[Group('integration')]
final class LiveTest extends TestCase
{
    public function testConnectedGraph(): void
    {
        $points = [
            Coordinate::fromLngLat(1.0012, 1.001),
            Coordinate::fromLngLat(1.002, 1.001),
            Coordinate::fromLngLat(1.0028, 1.001),
        ];
        $redis = new Redis(getenv('OSRM_TEST_REDIS'));
        $cache = new Psr16Cache(new RedisAdapter($redis, 'live'));
        foreach (ResponseFormat::cases() as $format) {
            $client = ClientFactory::create(getenv('OSRM_TEST_URL'), cache: $cache, responseFormat: $format);
            $request = new RouteRequest(
                $points,
                steps: true,
                geometries: Geometry::GeoJson,
                overview: Overview::Full,
                annotations: true,
            );
            $before = $redis->dbsize();
            $route = $client->route($request);
            self::assertSame($before + 1, $redis->dbsize());
            self::assertEquals($route, $client->route($request));
            self::assertEqualsWithDelta(178, $route->routes[0]->distance, 2);
            self::assertCount(2, $route->routes[0]->legs);
            self::assertNotEmpty($route->routes[0]->legs[0]->steps);
            self::assertNotEmpty($route->routes[0]->legs[1]->annotation->speed);
            $table = $client->table(new TableRequest($points, annotations: TableAnnotation::Both));
            self::assertEqualsWithDelta(178, $table->distances[0][2], 2);
            self::assertEqualsWithDelta($route->routes[0]->duration, $table->durations[0][2], 0.3);
            $nearest = $client->nearest(new NearestRequest([$points[0]]));
            self::assertSame('Main', $nearest->waypoints[0]->name);
            $skip = new NearestRequest([$points[0]], skipWaypoints: true);
            self::assertNull($client->nearest($skip)->waypoints);
            self::assertNull($client->nearest($skip)->waypoints);
            $subset = $client->table(new TableRequest(
                $points,
                sources: [2],
                destinations: [1, 0],
                annotations: TableAnnotation::Distance,
                skipWaypoints: true,
            ));
            self::assertNull($subset->sources);
            self::assertCount(1, $subset->distances);
            self::assertCount(2, $subset->distances[0]);
            self::assertNull($subset->durations);
            $match = $client->match(new MatchRequest(
                $points,
                steps: true,
                overview: Overview::None,
                annotations: [Annotation::Distance],
            ));
            self::assertNull($match->matchings[0]->geometry);
            self::assertNotEmpty($match->matchings[0]->legs[0]->annotation->distance);
            self::assertCount(3, $match->tracepoints);
            self::assertEqualsWithDelta(178, $match->matchings[0]->distance, 2);
            $trip = $client->trip(new TripRequest(
                $points,
                steps: true,
                overview: Overview::Simplified,
                annotations: [Annotation::Nodes, Annotation::Speed],
            ));
            self::assertNotEmpty($trip->trips[0]->legs[0]->annotation->nodes);
            self::assertEqualsWithDelta(356, $trip->trips[0]->distance, 4);
            $tile = new TileRequest(4118, 4073, 13);
            $bytes = $client->tile($tile)->body;
            self::assertNotSame('', $bytes);
            self::assertSame((string) $client->request('tile', 'driving', $tile->path)->getBody(), $bytes);
        }
    }

    public function testDisconnectedGraph(): void
    {
        $points = [Coordinate::fromLngLat(1.0012, 1.001), Coordinate::fromLngLat(1.022, 1.001)];
        $client = ClientFactory::create(getenv('OSRM_TEST_URL'));
        $table = $client->table(new TableRequest($points));
        self::assertNull($table->durations[0][1]);
        self::assertNull($table->durations[1][0]);
        $fallback = $client->table(new TableRequest($points, fallbackSpeed: 10));
        // v6.0.0 divides metres by the wire value into deciseconds.
        self::assertEqualsWithDelta(23.1, $fallback->durations[0][1], 0.3);
        foreach (ResponseFormat::cases() as $format) {
            try {
                $client->route(new RouteRequest($points, responseFormat: $format));
                self::fail('Expected disconnected route');
            } catch (NoRouteException $error) {
                self::assertSame(400, $error->status);
                self::assertSame('NoRoute', $error->osrmCode);
            }
        }
    }
}

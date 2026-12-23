<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\MalformedResponseException;
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\Request\TripRequest;
use PhpOsrm\ResponseFormat;
use PhpOsrm\ValueObject\Coordinate;
use PHPUnit\Framework\TestCase;

final class FlatBuffersTest extends TestCase
{
    private MockHandler $stub;
    private ClientInterface $client;
    private array $points;

    protected function setUp(): void
    {
        $this->stub = new MockHandler();
        $this->client = ClientFactory::create(
            'http://localhost/maps',
            httpClient: new Client(['handler' => $this->stub]),
            responseFormat: ResponseFormat::FlatBuffers,
        );
        $this->points = [Coordinate::fromLngLat(13.4, 52.5), Coordinate::fromLngLat(13.41, 52.51)];
    }

    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . "/fixtures/berlin/$name.flatbuffers");
    }

    public function testServices(): void
    {
        foreach (['route', 'table', 'nearest', 'match', 'trip'] as $name) {
            $this->stub->append(new Response(200, [], $this->fixture($name)));
        }
        $points = [...$this->points, Coordinate::fromLngLat(13.42, 52.52)];
        $result = $this->client->route(new RouteRequest(
            $points,
            steps: true,
            geometries: Geometry::GeoJson,
            annotations: true,
        ));
        self::assertSame(
            '/maps/route/v1/driving/13.4,52.5;13.41,52.51;13.42,52.52.flatbuffers?steps=true'
            . '&geometries=geojson&annotations=true',
            $this->stub->getLastRequest()->getRequestTarget(),
        );
        $route = $result->routes[0];
        self::assertEqualsWithDelta(4733.2, $route->distance, 0.001);
        self::assertEqualsWithDelta(614.3, $route->duration, 0.001);
        self::assertSame('LineString', $route->data->geometry->type);
        self::assertSame('depart', $route->data->legs[0]->steps[0]->maneuver->type);
        self::assertSame(12, $route->data->legs[0]->annotation->distance[0]);
        self::assertSame('Friedrichstraße', $result->waypoints[0]->name);

        $table = $this->client->table(new TableRequest($points, sources: [0], destinations: [1, 2]));
        self::assertCount(1, $table->sources);
        self::assertCount(2, $table->destinations);
        self::assertEqualsWithDelta(248.4, $table->durations[0][0], 0.001);
        self::assertEqualsWithDelta(3800.9, $table->distances[0][1], 0.001);

        $nearest = $this->client->nearest(new NearestRequest([$this->points[0]]));
        self::assertSame([8507892381, 21487242], $nearest->waypoints[0]->nodes);
        self::assertEqualsWithDelta(52.517034, $nearest->waypoints[0]->location[1], 0.000002);

        $match = $this->client->match(new MatchRequest([...$points, ...$this->points]));
        self::assertSame([1, 2], array_keys($match->tracepoints, null, true));
        self::assertSame(0, $match->tracepoints[0]->waypoint_index);
        self::assertSame(119.5, $match->matchings[0]->distance);
        self::assertSame('mfp_Ic_vpAoCXeAJ', $match->matchings[0]->data->geometry);

        $trip = $this->client->trip(new TripRequest($points));
        self::assertSame([0, 2, 1], array_column($trip->waypoints, 'waypoint_index'));
        self::assertEqualsWithDelta(7996.6, $trip->trips[0]->distance, 0.001);
    }

    public function testOverridesAndTile(): void
    {
        $this->stub->append(
            new Response(200, [], '{"code":"Ok","waypoints":[{"location":[0,0],"distance":0}]}'),
            new Response(200, [], $this->fixture('nearest')),
            new Response(200, [], "\0\xff"),
        );
        $origin = [Coordinate::fromLngLat(0, 0)];
        $this->client->nearest(new NearestRequest($origin, responseFormat: ResponseFormat::Json));
        self::assertSame('/maps/nearest/v1/driving/0,0', $this->stub->getLastRequest()->getRequestTarget());
        $json = ClientFactory::create('http://localhost', httpClient: new Client(['handler' => $this->stub]));
        $json->nearest(new NearestRequest($origin, responseFormat: ResponseFormat::FlatBuffers));
        self::assertSame('/nearest/v1/driving/0,0.0.flatbuffers', $this->stub->getLastRequest()->getRequestTarget());
        self::assertSame("\0\xff", $this->client->tile(new TileRequest(0, 0, 12))->body);
        self::assertSame('/maps/tile/v1/driving/tile(0,0,12).mvt', $this->stub->getLastRequest()->getRequestTarget());
    }

    public function testZeroCellsAbsentAndEmptyVectors(): void
    {
        $body = $this->fixture('table-skip');
        $this->stub->append(new Response(200, [], $body));
        $request = new TableRequest($this->points, fallbackSpeed: 5, skipWaypoints: true);
        $table = $this->client->table($request);
        self::assertSame(0.0, $table->durations[0][0]);
        self::assertEqualsWithDelta(256.2, $table->durations[1][0], 0.001);
        self::assertNull($table->distances);
        self::assertNull($table->sources);
        self::assertNull($table->destinations);
        self::assertSame([], $table->fallbackSpeedCells);

        // Change the fixture's column count without changing the vector.
        $this->stub->append(new Response(200, [], substr_replace($body, pack('v', 3), 56, 2)));
        $this->expectException(ResponseException::class);
        $this->client->table($request);
    }

    public function testRoundedNorthInBinaryManeuversAndIntersections(): void
    {
        $body = $this->fixture('route');
        $request = new RouteRequest([...$this->points, $this->points[0]], steps: true);
        $offsets = [15910 => 'bearing_after', 15006 => 'bearing_before', 15884 => 'bearings[0]'];
        $rounded = $body;
        foreach ($offsets as $offset => $field) {
            $rounded = substr_replace($rounded, pack('v', 360), $offset, 2);
            $invalid = substr_replace($body, pack('v', 361), $offset, 2);
            $this->stub->append(new Response(200, [], $invalid));
            try {
                $this->client->route($request);
                self::fail('Out-of-range binary bearing accepted');
            } catch (MalformedResponseException $error) {
                self::assertStringEndsWith($field, $error->fieldPath);
            }
        }
        $this->stub->append(new Response(200, [], $rounded));
        $steps = $this->client->route($request)->routes[0]->legs[0]->steps;
        self::assertSame(0, $steps[0]->maneuver->bearing_after);
        self::assertSame(0, $steps[1]->maneuver->bearing_before);
        self::assertSame(0, $steps[0]->intersections[0]->bearings[0]);
    }

    public function testEmptyLegVectorUsesSharedFieldValidation(): void
    {
        $body = $this->fixture('route');
        self::assertSame(pack('V', 2), substr($body, 788, 4));
        $this->stub->append(new Response(200, [], substr_replace($body, pack('V', 0), 788, 4)));
        try {
            $this->client->route(new RouteRequest([...$this->points, $this->points[0]]));
            self::fail('Empty FlatBuffers legs accepted');
        } catch (MalformedResponseException $error) {
            self::assertSame('$.routes[0].legs', $error->fieldPath);
        }
    }

    public function testServerErrorsAndCorruption(): void
    {
        $nearest = $this->fixture('nearest');
        $cases = [
            [200, substr_replace($nearest, pack('V', 22), 0, 4), null], // unaligned root
            [200, substr_replace($nearest, pack('v', 11), 8, 2), null], // odd vtable
            [200, substr_replace($nearest, pack('v', 8), 18, 2), null], // field beyond object
            [200, substr_replace($nearest, pack('V', 0x7fffffff), 28, 4), null], // vector length
            [200, substr_replace($nearest, pack('V', 0), 32, 4), null], // self-reference
            [200, substr_replace($nearest, pack('v', 31), 44, 2), null], // unaligned float
            [200, substr_replace($nearest, pack('v', 35), 48, 2), null], // unaligned Position
            [200, substr_replace($nearest, pack('v', 8), 50, 2), null], // Uint64Pair at 52+8
            [200, substr_replace($nearest, pack('g', NAN), 88, 4), null], // invalid position
            [200, substr_replace($nearest, "\xff", 100, 1), null], // invalid UTF-8
            [200, substr_replace($nearest, 'x', 212, 1), null], // missing NUL
            [400, $this->fixture('error'), 'NoSegment'],
            [200, $this->fixture('error'), 'NoSegment'],
            [400, '{"code":"InvalidQuery"}', 'InvalidQuery'],
            [200, '{"code":"Ok"}', null],
            [502, '<html>gateway error</html>', null],
            [200, '', null],
            [200, str_repeat("\0", 128), null],
            [200, substr($nearest, 0, -8), null],
            [200, substr($nearest, 0, -1), null],
            [200, str_replace(pack('V', 112), pack('V', 2147483647), $nearest), null],
            [200, $this->fixture('route'), null],
        ];
        foreach ($cases as [$status, $body, $code]) {
            $this->stub->append(new Response($status, [], $body));
            try {
                $this->client->nearest(new NearestRequest([$this->points[0]]));
                self::fail('Expected ResponseException.');
            } catch (ResponseException $error) {
                self::assertSame($status, $error->status);
                self::assertSame($code, $error->osrmCode);
            }
        }
    }
}

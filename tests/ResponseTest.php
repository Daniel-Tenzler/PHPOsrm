<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\ClientFactory;
use PhpOsrm\Exception\ApiException;
use PhpOsrm\Exception\AuthenticationException;
use PhpOsrm\Exception\InvalidRequestException;
use PhpOsrm\Exception\MalformedResponseException;
use PhpOsrm\Exception\NoMatchException;
use PhpOsrm\Exception\NoRouteException;
use PhpOsrm\Exception\NoSegmentException;
use PhpOsrm\Exception\NoTableException;
use PhpOsrm\Exception\NoTripsException;
use PhpOsrm\Exception\OsrmException;
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\Exception\TooBigException;
use PhpOsrm\Exception\TransportException;
use PhpOsrm\Exception\ValidationException;
use PhpOsrm\FlatBuffers\Decoder;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Response\LineString;
use PhpOsrm\Response\MatchResponse;
use PhpOsrm\Response\NearestResponse;
use PhpOsrm\Response\RouteResponse;
use PhpOsrm\Response\TableResponse;
use PhpOsrm\Response\TileResponse;
use PhpOsrm\Response\TripResponse;
use PhpOsrm\ResponseFormat;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

final class ResponseTest extends TestCase
{
    private function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . '/fixtures/' . $name);
    }

    public function testFullAndMinimal(): void
    {
        foreach (ResponseFormat::cases() as $format) {
            $file = $format === ResponseFormat::Json ? 'full.json' : 'route.flatbuffers';
            $result = new RouteResponse(new Response(200, [], $this->fixture("berlin/$file")), $format);
            $route = $result->routes[0];
            self::assertInstanceOf(LineString::class, $route->geometry);
            self::assertEqualsWithDelta(13.38882, $route->geometry->coordinates[0][0], 0.00001);
            self::assertSame('routability', $route->weight_name);
            $leg = $route->legs[0];
            self::assertSame('depart', $leg->steps[0]->maneuver->type);
            self::assertSame(354, $leg->steps[0]->maneuver->bearing_after);
            self::assertSame([true], $leg->steps[0]->intersections[0]->entry);
            $lane = $leg->steps[1]->intersections[6]->lanes[2];
            self::assertTrue($lane->valid);
            self::assertSame(['straight'], $lane->indications);
            self::assertSame(['lua profile'], $leg->annotation->metadata->datasource_names);
            if ($format === ResponseFormat::Json) {
                self::assertSame(10287150310, $leg->annotation->nodes[3]);
            } else {
                self::assertSame(12, $leg->annotation->distance[0]);
            }
            $route->data->legs[0]->steps[0]->maneuver->type = 'edited';
            self::assertSame('depart', $leg->steps[0]->maneuver->type);
        }
        $minimal = new RouteResponse(new Response(200, [], $this->fixture('berlin/minimal.json')));
        self::assertNull($minimal->routes[0]->geometry);
        self::assertNull($minimal->routes[0]->legs[0]->annotation);
        self::assertSame([], $minimal->routes[0]->legs[0]->steps);
        self::assertNull($minimal->waypoints);
    }

    public function testOrderingAndNulls(): void
    {
        $split = new MatchResponse(new Response(200, [], $this->fixture('match.json')));
        self::assertSame('AAEE', $split->matchings[1]->geometry);
        self::assertSame(0.85, $split->matchings[$split->tracepoints[3]->matchings_index]->confidence);
        self::assertNull($split->tracepoints[2]);
        $trace = str_replace('"waypoint_index":1', '"waypoint_index":null', $this->fixture('match.json'));
        $match = new MatchResponse(new Response(200, [], $trace));
        self::assertNull($match->tracepoints[1]->waypoint_index);
        self::assertSame(1, $match->tracepoints[1]->alternatives_count);
        $trip = new TripResponse(new Response(200, [], $this->fixture('trip.json')));
        self::assertSame(2, $trip->waypoints[1]->waypoint_index);
        self::assertSame(0, $trip->waypoints[1]->trips_index);
        $table = new TableResponse(new Response(200, [], '{"code":"Ok","distances":[[null,1],[0,null]]}'));
        self::assertSame([[null, 1], [0, null]], $table->distances);
        self::assertNull($table->durations);
    }

    public function testUnknownFieldsAndEnumValues(): void
    {
        $data = json_decode($this->fixture('berlin/full.json'));
        $data->data_version = '2026-12-22';
        $step = $data->routes[0]->legs[0]->steps[0];
        $step->new_field = ['future'];
        $step->maneuver->type = 'future';
        $result = new RouteResponse(new Response(200, [], json_encode($data)));
        self::assertSame('2026-12-22', $result->dataVersion);
        self::assertSame('future', $result->routes[0]->legs[0]->steps[0]->maneuver->type);
        $lane = Decoder::normalize('Lane', (object) ['indications' => [99]]);
        self::assertSame(['unknown:99'], $lane->indications);
    }

    public function testMalformedFieldPaths(): void
    {
        $data = json_decode($this->fixture('berlin/full.json'));
        $data->routes[0]->legs[0]->steps[0]->maneuver->location[1] = 'secret';
        $cases = [
            [RouteResponse::class, '{"code":"Ok","routes":[{"distance":1,"duration":2,"legs":[]}]}',
                '$.routes[0].legs'],
            [RouteResponse::class, json_encode($data), '$.routes[0].legs[0].steps[0].maneuver.location[1]'],
            [RouteResponse::class, '{"routes":[]}', '$.code'],
            [RouteResponse::class, '{"code":"Ok","routes":[]}', '$.routes'],
            [RouteResponse::class, '{"code":"Ok","routes":[{"distance":1e999}]}', '$.routes[0].distance'],
            [RouteResponse::class, '{"code":"Ok","routes":[{"distance":1,"duration":2}]}', '$.routes[0].legs'],
            [NearestResponse::class, '{"code":"Ok","waypoints":[{}]}', '$.waypoints[0].location'],
            [MatchResponse::class, '{"code":"Ok","matchings":[null]}', '$.matchings[0]'],
            [TableResponse::class, '{"code":"Ok","durations":[[0],[1,2]]}', '$.durations[1]'],
            [TableResponse::class, '{"code":"Ok","durations":[[false]]}', '$.durations[0][0]'],
            [TableResponse::class, '{"code":"Ok","durations":[[0]],"distances":[[1,2]]}', '$.distances[0]'],
            [TableResponse::class, '{"code":"Ok","durations":[[0]],"fallback_speed_cells":[[0,2]]}',
                '$.fallback_speed_cells[0]'],
        ];
        foreach ([-0.1, 1.1] as $confidence) {
            $match = json_decode($this->fixture('match.json'));
            $match->matchings[0]->confidence = $confidence;
            $cases[] = [MatchResponse::class, json_encode($match), '$.matchings[0].confidence'];
        }
        foreach (['matchings_index', 'waypoint_index'] as $name) {
            $match = json_decode($this->fixture('match.json'));
            $match->tracepoints[0]->$name = 2;
            $cases[] = [MatchResponse::class, json_encode($match), '$.tracepoints[0].' . $name];
        }
        foreach (['in', 'out', 'bearings', 'bearing_before', 'bearing_after'] as $name) {
            $route = json_decode($this->fixture('berlin/full.json'));
            $step = $route->routes[0]->legs[0]->steps[0];
            $path = '$.routes[0].legs[0].steps[0].';
            if (str_starts_with($name, 'bearing_')) {
                $step->maneuver->$name = 360;
                $path .= 'maneuver.' . $name;
            } else {
                $intersection = $step->intersections[0];
                $path .= 'intersections[0].' . $name;
                if ($name === 'bearings') {
                    $intersection->bearings[0] = 360;
                    $path .= '[0]';
                } else {
                    $intersection->$name = count($intersection->bearings);
                }
            }
            $cases[] = [RouteResponse::class, json_encode($route), $path];
        }
        foreach ($cases as [$class, $body, $path]) {
            try {
                new $class(new Response(200, [], $body));
                self::fail('Malformed success accepted');
            } catch (MalformedResponseException $error) {
                self::assertSame($path, $error->fieldPath);
                self::assertStringContainsString($path, $error->getMessage());
                self::assertStringNotContainsString('secret', $error->getMessage());
            }
        }
    }

    public function testApiCodes(): void
    {
        $codes = [
            'NoRoute' => NoRouteException::class,
            'NoSegment' => NoSegmentException::class,
            'NoTable' => NoTableException::class,
            'NoMatch' => NoMatchException::class,
            'NoTrips' => NoTripsException::class,
            'TooBig' => TooBigException::class,
            'InvalidOptions' => InvalidRequestException::class,
            'UnknownSecretCode' => ApiException::class,
        ];
        foreach ($codes as $code => $class) {
            $response = new Response(400, [], json_encode(['code' => $code, 'message' => 'Secret 13.38882']));
            foreach ([RouteResponse::class, TileResponse::class] as $service) {
                try {
                    new $service($response);
                    self::fail('Error accepted');
                } catch (ApiException $error) {
                    self::assertSame($class, $error::class);
                    self::assertSame($code, $error->osrmCode);
                    self::assertSame(400, $error->status);
                    self::assertStringNotContainsString('Secret', $error->getMessage());
                    self::assertStringNotContainsString('13.38882', $error->getMessage());
                }
            }
        }
        $this->expectException(NoSegmentException::class);
        $error = new Response(400, [], $this->fixture('berlin/error.flatbuffers'));
        new NearestResponse($error, ResponseFormat::FlatBuffers);
    }

    public function testProxyAndAuthenticationFailures(): void
    {
        $cases = [
            [401, '', AuthenticationException::class, null],
            [403, '{"code":"Denied","message":"secret"}', AuthenticationException::class, 'Denied'],
            [502, '<html>secret</html>', MalformedResponseException::class, null],
            [500, '', MalformedResponseException::class, null],
            [400, '{"code":"secret"', MalformedResponseException::class, null],
        ];
        foreach ($cases as [$status, $body, $class, $code]) {
            foreach ([RouteResponse::class, TileResponse::class] as $service) {
                try {
                    new $service(new Response($status, [], $body));
                    self::fail('Unexpected success');
                } catch (ResponseException $error) {
                    self::assertInstanceOf($class, $error);
                    self::assertSame($status, $error->status);
                    self::assertSame($code, $error->osrmCode);
                    self::assertStringNotContainsString('secret', $error->getMessage());
                }
            }
        }
    }

    public function testSpecificAndCommonCatches(): void
    {
        $stub = new MockHandler([new Response(400, [], '{"code":"NoRoute"}')]);
        $client = ClientFactory::create('http://localhost', httpClient: new Client(['handler' => $stub]));
        try {
            $client->route(new RouteRequest([]));
            self::fail('Expected invalid request');
        } catch (OsrmException $error) {
            self::assertInstanceOf(ValidationException::class, $error);
            self::assertNull($stub->getLastRequest());
        }
        try {
            new RouteResponse(new Response(400, [], '{"code":"NoRoute"}'));
            self::fail('Expected NoRoute');
        } catch (NoRouteException $error) {
            self::assertInstanceOf(OsrmException::class, $error);
        }
    }

    public function testLazyStreamFailureDoesNotExposePayload(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willThrowException(new \RuntimeException('private payload'));
        try {
            new TileResponse(new Response(200, [], $stream));
            self::fail('Expected stream failure');
        } catch (TransportException $error) {
            self::assertStringNotContainsString('private', $error->getMessage());
            self::assertNull($error->getPrevious());
        }
    }
}

<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\Exception\ValidationException;
use PhpOsrm\Request\Annotation;
use PhpOsrm\Request\Approach;
use PhpOsrm\Request\Destination;
use PhpOsrm\Request\FallbackCoordinate;
use PhpOsrm\Request\Gaps;
use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\Overview;
use PhpOsrm\Request\Radius;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\Snapping;
use PhpOsrm\Request\Source;
use PhpOsrm\Request\Straight;
use PhpOsrm\Request\Subset;
use PhpOsrm\Request\TableAnnotation;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\Request\TripRequest;
use PhpOsrm\ValueObject\Bearing;
use PhpOsrm\ValueObject\Coordinate;
use PhpOsrm\ValueObject\EncodedPolyline;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceTest extends TestCase
{
    private MockHandler $stub;
    private ClientInterface $client;
    private array $points;

    protected function setUp(): void
    {
        $this->points = [
            Coordinate::fromLatLng(52.5, 13.4),
            Coordinate::fromLngLat(13.41, 52.51),
            Coordinate::fromLngLat(13.42, 52.52),
        ];
        $this->stub = new MockHandler();
        $this->client = ClientFactory::create(
            'http://localhost/maps/',
            httpClient: new Client(['handler' => $this->stub]),
        );
    }

    private function fixture(string $name): void
    {
        $this->stub->append(new Response(200, [], file_get_contents(__DIR__ . "/fixtures/$name.json")));
    }

    private function target(string $expected): void
    {
        self::assertSame('/maps/' . $expected, $this->stub->getLastRequest()->getRequestTarget());
    }

    public function testRoute(): void
    {
        $data = json_decode(file_get_contents(__DIR__ . '/fixtures/berlin/full.json'));
        unset($data->waypoints);
        $this->stub->append(new Response(200, [], json_encode($data, JSON_THROW_ON_ERROR)));
        $result = $this->client->route(new RouteRequest(
            $this->points,
            profile: 'car_custom-1',
            alternatives: 2,
            steps: true,
            geometries: Geometry::GeoJson,
            overview: Overview::Full,
            annotations: [Annotation::Nodes, Annotation::Speed],
            continueStraight: false,
            waypoints: [0, 1, 2],
            bearings: [null, new Bearing(360, 180), null],
            radiuses: [0, null, Radius::Unlimited],
            hints: [str_repeat('a', 112), null, null],
            approaches: [Approach::Curb, null, Approach::Opposite],
            generateHints: false,
            exclude: ['toll', 'motorway'],
            snapping: Snapping::Any,
            skipWaypoints: true,
        ));
        $this->target(
            'route/v1/car_custom-1/13.4,52.5;13.41,52.51;13.42,52.52?alternatives=2&steps=true'
            . '&geometries=geojson&overview=full&annotations=nodes%2Cspeed&continue_straight=false&waypoints=0%3B1%3B2'
            . '&bearings=%3B360%2C180%3B&radiuses=0%3B%3Bunlimited&hints=' . str_repeat('a', 112) . '%3B%3B'
            . '&approaches=curb%3B%3Bopposite&generate_hints=false&exclude=toll%2Cmotorway'
            . '&snapping=any&skip_waypoints=true'
        );
        self::assertCount(1, $result->routes);
        self::assertSame(4733.2, $result->routes[0]->distance);
        self::assertSame('LineString', $result->routes[0]->data->geometry->type);
        self::assertNull($result->waypoints);
    }

    public function testDefaults(): void
    {
        $this->fixture('berlin/route');
        $this->client->route(new RouteRequest($this->points));
        $this->target('route/v1/driving/13.4,52.5;13.41,52.51;13.42,52.52');
        self::assertSame('180,-90', (string) Coordinate::fromLatLng(-90, 180));
        self::assertSame('-13.123456789,52.7', (string) Coordinate::fromLngLat(-13.123456789, 52.7));
        $request = new RouteRequest(
            new EncodedPolyline('??AA'),
            alternatives: 0,
            continueStraight: Straight::Default,
            annotations: Annotation::cases(),
        );
        self::assertSame('polyline(??AA)', $request->path);
        self::assertSame([
            'alternatives' => '0',
            'annotations' => 'nodes,distance,duration,datasources,weight,speed',
            'continue_straight' => 'default',
        ], $request->options);
    }

    public function testTable(): void
    {
        $this->fixture('table');
        $result = $this->client->table(new TableRequest(
            new EncodedPolyline('??AABB', 6),
            sources: [0],
            destinations: [1, 2],
            annotations: TableAnnotation::Both,
            fallbackSpeed: 5,
            fallbackCoordinate: FallbackCoordinate::Snapped,
            scaleFactor: 1.5,
        ));
        $this->target(
            'table/v1/driving/polyline6(%3F%3FAABB)?sources=0&destinations=1%3B2&annotations=duration%2Cdistance'
            . '&fallback_speed=5&fallback_coordinate=snapped&scale_factor=1.5'
        );
        self::assertSame([[83.5, 145]], $result->durations);
        self::assertSame([[524, 725]], $result->distances);
        self::assertSame([[0, 1]], $result->fallbackSpeedCells);
        $this->stub->append(new Response(200, [], '{"code":"Ok","durations":[[0,null,1]]}'));
        $result = $this->client->table(new TableRequest(
            $this->points,
            sources: [0],
            destinations: Subset::All,
            skipWaypoints: true,
        ));
        self::assertSame([[0, null, 1]], $result->durations);
        self::assertNull($result->distances);
    }

    public function testEncodedPolylineAndLocale(): void
    {
        $locale = setlocale(LC_NUMERIC, '0');
        try {
            setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'German_Germany.1252');
            self::assertSame('13.4,52.5', (string) $this->points[0]);
            $this->fixture('berlin/route');
            $line = new EncodedPolyline('_p~iF~ps|U_ulLnnqC_mqNvxq`@');
            self::assertSame(3, $line->count);
            $this->client->route(new RouteRequest($line, alternatives: false, radiuses: [null, 1.25, null]));
            $this->target(
                'route/v1/driving/polyline(_p~iF~ps%7CU_ulLnnqC_mqNvxq%60%40)?alternatives=false&radiuses=%3B1.25%3B'
            );
        } finally {
            setlocale(LC_NUMERIC, $locale);
        }
    }

    public function testPrecisionAndCustomProfile(): void
    {
        $old = ini_set('serialize_precision', '4');
        $precision = ini_set('precision', '3');
        $locale = setlocale(LC_NUMERIC, '0');
        try {
            setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'German_Germany.1252');
            $a = Coordinate::fromLngLat(13.388861, -0.000000123456);
            $b = Coordinate::fromLngLat(13.388862, -0.0);
            $request = new TableRequest(
                [$a, $b],
                fallbackSpeed: 1.23456789,
                scaleFactor: 0.000001234567,
                radiuses: [0.123456789, 0],
            );
            self::assertSame('13.388861,-0.000000123456;13.388862,0', $request->path);
            self::assertSame('1.23456789', $request->options['fallback_speed']);
            self::assertSame('0.000001234567', $request->options['scale_factor']);
            self::assertSame('0.123456789;0', $request->options['radiuses']);
            self::assertSame('4', ini_get('serialize_precision'));
        } finally {
            ini_set('serialize_precision', $old);
            ini_set('precision', $precision);
            setlocale(LC_NUMERIC, $locale);
        }
        $this->fixture('berlin/route');
        $this->client->route(new RouteRequest($this->points, 'car.v2~region:fast'));
        $this->target('route/v1/car.v2~region:fast/13.4,52.5;13.41,52.51;13.42,52.52');
    }

    public function testInvalidProfileNeverSent(): void
    {
        foreach (['.', '..', '../car', '%2e%2e', 'car?x', 'car#x', 'car\\bike'] as $profile) {
            try {
                $this->client->route(new RouteRequest($this->points, profile: $profile));
                self::fail('Expected profile rejection');
            } catch (ConfigurationException) {
                self::assertNull($this->stub->getLastRequest());
            }
        }
    }

    public function testNearest(): void
    {
        $this->fixture('nearest');
        $result = $this->client->nearest(new NearestRequest([$this->points[0]], number: 2));
        $this->target('nearest/v1/driving/13.4,52.5?number=2');
        self::assertSame([0.68, 6.12], array_column($result->waypoints, 'distance'));
    }

    public function testMatch(): void
    {
        $this->fixture('match');
        $result = $this->client->match(new MatchRequest(
            new EncodedPolyline('??AABBCCDD'),
            steps: false,
            geometries: Geometry::Polyline6,
            overview: Overview::Simplified,
            annotations: false,
            timestamps: [0, 5, 7, 100, 110],
            gaps: Gaps::Split,
            tidy: false,
            radiuses: [1.5, null, 3, 4, 5],
        ));
        $this->target(
            'match/v1/driving/polyline(%3F%3FAABBCCDD)?steps=false&geometries=polyline6&overview=simplified'
            . '&annotations=false&timestamps=0%3B5%3B7%3B100%3B110&gaps=split&tidy=false'
            . '&radiuses=1.5%3B%3B3%3B4%3B5'
        );
        self::assertCount(2, $result->matchings);
        self::assertNull($result->tracepoints[2]);
        self::assertSame(1, $result->tracepoints[3]->matchings_index);
        $single = new MatchRequest($this->points, timestamps: [1, 1, 3], gaps: Gaps::Ignore, waypoints: [0, 2]);
        self::assertSame(['timestamps' => '1;1;3', 'gaps' => 'ignore', 'waypoints' => '0;2'], $single->options);
    }

    public function testTrip(): void
    {
        $this->fixture('trip');
        $result = $this->client->trip(new TripRequest(
            $this->points,
            roundtrip: false,
            source: Source::First,
            destination: Destination::Any,
            steps: false,
            geometries: Geometry::Polyline,
            overview: Overview::None,
            annotations: false,
        ));
        $this->target(
            'trip/v1/driving/13.4,52.5;13.41,52.51;13.42,52.52?roundtrip=false&source=first&destination=any'
            . '&steps=false&geometries=polyline&overview=false&annotations=false'
        );
        self::assertSame([0, 2, 1], array_column($result->waypoints, 'waypoint_index'));
        self::assertSame(300.0, $result->trips[0]->duration);
        foreach (Source::cases() as $source) {
            foreach (Destination::cases() as $end) {
                foreach ([true, false] as $round) {
                    if ($round || $source === Source::First || $end === Destination::Last) {
                        $request = new TripRequest($this->points, 'foot', $round, $source, $end);
                        self::assertSame($end->value, $request->options['destination']);
                    }
                }
            }
        }
    }

    public function testTile(): void
    {
        $bytes = hex2bin(trim(file_get_contents(__DIR__ . '/fixtures/tile.hex'))) . "\0\xff";
        $this->stub->append(new Response(200, ['Content-Type' => 'application/x-protobuf'], $bytes));
        self::assertSame($bytes, $this->client->tile(new TileRequest(0, 4095, 12))->body);
        $this->target('tile/v1/driving/tile(0,4095,12).mvt');
        $this->stub->append(new Response(404, [], '{"code":"InvalidValue"}'));
        try {
            $this->client->tile(new TileRequest(524287, 0, 19));
            self::fail('Expected tile failure');
        } catch (ResponseException $error) {
            self::assertSame(404, $error->status);
            self::assertSame('InvalidValue', $error->osrmCode);
        }
    }

    public function testApiError(): void
    {
        $this->stub->append(new Response(400, [], '{"code":"NoRoute"}'));
        $this->expectException(ResponseException::class);
        $this->client->route(new RouteRequest($this->points));
    }

    public static function invalid(): iterable
    {
        $p = new EncodedPolyline('??AA');
        yield [fn() => Coordinate::fromLngLat(INF, 0)];
        yield [fn() => Coordinate::fromLatLng(NAN, 1)];
        yield [fn() => Coordinate::fromLatLng(-91, 1)];
        yield [fn() => Coordinate::fromLngLat(181, 1)];
        yield [fn() => new Bearing(-1, 0)];
        yield [fn() => new Bearing(0, 181)];
        yield [fn() => new EncodedPolyline('???')];
        yield [fn() => new EncodedPolyline('??_', 6)];
        yield [fn() => new EncodedPolyline('??', 7)];
        yield [fn() => new EncodedPolyline('_p~iF~ps|U_ulLnnqC_mqNvxq`@_p~iF~ps|U')];
        yield [fn() => new RouteRequest([]), 'At least two coordinates are required.'];
        yield [fn() => new RouteRequest(new EncodedPolyline('??')), 'At least two coordinates are required.'];
        yield [fn() => new RouteRequest([1, 2])];
        yield [fn() => new RouteRequest($p, alternatives: -1)];
        yield [fn() => new RouteRequest($p, bearings: [null])];
        yield [fn() => new RouteRequest($p, approaches: [null, 'bad'])];
        yield [fn() => new RouteRequest($p, radiuses: [null, -1])];
        yield [fn() => new RouteRequest($p, hints: ['a;b', null])];
        yield [fn() => new RouteRequest($p, exclude: ['a,b'])];
        yield [fn() => new RouteRequest($p, annotations: [])];
        yield [fn() => new RouteRequest($p, waypoints: [1])];
        yield [fn() => new TableRequest($p, sources: [2])];
        yield [fn() => new TableRequest($p, destinations: [-1])];
        yield [fn() => new TableRequest($p, fallbackSpeed: 0)];
        yield [fn() => new TableRequest($p, scaleFactor: INF)];
        yield [fn() => new NearestRequest([]), 'Nearest requires exactly one coordinate.'];
        yield [fn() => new NearestRequest($p), 'Nearest requires exactly one coordinate.'];
        yield [fn() => new NearestRequest(new EncodedPolyline('??'), number: 0)];
        yield [fn() => new MatchRequest($p, timestamps: [2, 1])];
        yield [fn() => new MatchRequest($p, timestamps: [-1, 0])];
        yield [fn() => new MatchRequest($p, timestamps: [1])];
        yield [fn() => new MatchRequest($p, radiuses: [null, Radius::Unlimited])];
        yield [fn() => new TripRequest($p, roundtrip: false)];
        yield [fn() => new TripRequest($p, 'bike', false, Source::Any, Destination::Any)];
        yield [fn() => new TileRequest(0, 0, 11)];
        yield [fn() => new TileRequest(0, 0, 20)];
        yield [fn() => new TileRequest(-1, 0, 12)];
        yield [fn() => new TileRequest(0, 4096, 12)];
    }

    #[DataProvider('invalid')]
    public function testValidation(callable $build, ?string $message = null): void
    {
        $this->expectException(ValidationException::class);
        if ($message !== null) {
            $this->expectExceptionMessage($message);
        }
        try {
            $build();
        } finally {
            self::assertNull($this->stub->getLastRequest());
        }
    }
}

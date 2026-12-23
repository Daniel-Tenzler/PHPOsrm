<?php

declare(strict_types=1);

use PhpOsrm\ClientFactory;
use PhpOsrm\Exception\NoSegmentException;
use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\TableAnnotation;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Request\TileRequest;
use PhpOsrm\Request\TripRequest;
use PhpOsrm\Response\MatchResponse;
use PhpOsrm\Response\NearestResponse;
use PhpOsrm\Response\RouteResponse;
use PhpOsrm\Response\TableResponse;
use PhpOsrm\Response\TripResponse;
use PhpOsrm\ResponseFormat;
use PhpOsrm\ValueObject\Coordinate;

require __DIR__ . '/bootstrap.php';

$points = berlin();
$origin = Coordinate::fromLngLat(0, 0);
$trace = [
    $points[0],
    Coordinate::fromLngLat(13.38875, 52.51740),
    $origin,
    Coordinate::fromLngLat(13.38865, 52.51775),
    Coordinate::fromLngLat(13.38855, 52.51810),
];
$requests = [
    'route' => new RouteRequest($points, steps: true, geometries: Geometry::GeoJson, annotations: true),
    'nearest' => new NearestRequest([$points[0]]),
    'table' => new TableRequest($points, sources: [0], destinations: [1, 2], annotations: TableAnnotation::Both),
    'match' => new MatchRequest($trace),
    'trip' => new TripRequest($points),
];
foreach (ResponseFormat::cases() as $format) {
    $client = ClientFactory::create(getenv('OSRM_BASE_URL') ?: 'http://127.0.0.1:5000', responseFormat: $format);
    foreach ($requests as $service => $request) {
        $path = $request->path . ($format === ResponseFormat::FlatBuffers ? '.flatbuffers' : '');
        $bytes = strlen((string) $client->request($service, 'driving', $path, $request->options)->getBody());
        $client->$service($request); // warm up
        $times = $peaks = [];
        for ($i = 0; $i < 11; ++$i) {
            unset($result);
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $start = hrtime(true);
            $result = $client->$service($request);
            $times[] = (hrtime(true) - $start) / 1e6;
            $peaks[] = memory_get_peak_usage() - $before;
        }
        sort($times);
        sort($peaks);
        $sample = match (true) {
            $result instanceof RouteResponse => [$result->routes[0]->distance, $result->routes[0]->duration],
            $result instanceof NearestResponse => [
                $result->waypoints[0]->location ?? null,
                $result->waypoints[0]->nodes ?? null,
            ],
            $result instanceof TableResponse => [$result->durations, $result->distances],
            $result instanceof MatchResponse => [
                $result->matchings[0]->distance,
                array_keys($result->tracepoints ?? [], null, true),
            ],
            $result instanceof TripResponse => [
                $result->trips[0]->distance,
                array_column($result->waypoints ?? [], 'waypoint_index'),
            ],
        };
        printf(
            "%s %s %d B %.3f ms %d B peak %s\n",
            $format->name,
            $service,
            $bytes,
            $times[5],
            $peaks[5],
            json_encode($sample)
        );
    }
    try {
        $client->nearest(new NearestRequest([$origin], radiuses: [1]));
        throw new RuntimeException('Expected NoSegment.');
    } catch (NoSegmentException $error) {
        if ($error->status !== 400 || $error->osrmCode !== 'NoSegment') {
            throw $error;
        }
    }
    $tile = $client->tile(new TileRequest(4400, 2686, 13));
    $raw = $client->request('tile', 'driving', 'tile(4400,2686,13).mvt');
    if ($tile->body !== (string) $raw->getBody()) {
        throw new RuntimeException('Tile mismatch.');
    }
    printf("NoSegment and %d MVT bytes verified\n", strlen($tile->body));
}

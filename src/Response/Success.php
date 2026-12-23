<?php

declare(strict_types=1);

namespace PhpOsrm\Response;

use PhpOsrm\Exception\MalformedResponseException;
use PhpOsrm\Request\Annotation as RequestedAnnotation;
use PhpOsrm\Request\MatchRequest;
use PhpOsrm\Request\NearestRequest;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Request\TableRequest;
use PhpOsrm\Request\TripRequest;

/** @internal Constraints that cannot be inferred from a response alone. */
final class Success
{
    public static function validate(object $request, object $result): void
    {
        if ($result instanceof TileResponse) {
            return;
        }
        if ($request instanceof NearestRequest && $result instanceof NearestResponse) {
            $count = count($result->waypoints ?? []);
            if ($count > (int) ($request->options['number'] ?? 1) || ($count === 0 && !self::skip($request->options))) {
                self::invalid('waypoints');
            }
        } elseif ($request instanceof TableRequest && $result instanceof TableResponse) {
            self::table($request, $result);
        } elseif ($request instanceof MatchRequest && $result instanceof MatchResponse) {
            self::points('tracepoints', $result->tracepoints, $request->coordinateCount, self::skip($request->options));
            self::paths('matchings', $result->matchings, $request->options);
        } elseif ($request instanceof RouteRequest && $result instanceof RouteResponse) {
            self::points('waypoints', $result->waypoints, $request->coordinateCount, self::skip($request->options));
            $legs = self::size($request->options['waypoints'] ?? 'all', $request->coordinateCount) - 1;
            foreach ($result->routes as $i => $route) {
                if (count($route->legs) !== $legs) {
                    self::invalid("routes[$i].legs");
                }
            }
            self::paths('routes', $result->routes, $request->options);
        } elseif ($request instanceof TripRequest && $result instanceof TripResponse) {
            self::points('waypoints', $result->waypoints, $request->coordinateCount, self::skip($request->options));
            $open = ($request->options['roundtrip'] ?? 'true') === 'false';
            $stops = [];
            foreach ($result->trips as $trip) {
                $stops[] = count($trip->legs) + (int) $open;
            }
            if (array_sum($stops) !== $request->coordinateCount) {
                self::invalid('trips');
            }
            $seen = [];
            foreach ($result->waypoints ?? [] as $i => $point) {
                $trip = $point->trips_index;
                $index = $point->waypoint_index;
                if (!isset($stops[$trip])) {
                    self::invalid("waypoints[$i].trips_index");
                }
                if ($index >= $stops[$trip] || isset($seen[$trip][$index])) {
                    self::invalid("waypoints[$i].waypoint_index");
                }
                $seen[$trip][$index] = true;
            }
            self::paths('trips', $result->trips, $request->options);
        } else {
            throw new \LogicException('Mismatched OSRM request and response.');
        }
    }

    /**
     * @param list<Route> $routes
     * @param array<string,string> $options
     */
    private static function paths(string $name, array $routes, array $options): void
    {
        $selection = $options['annotations'] ?? 'false';
        $annotations = match ($selection) {
            'true' => RequestedAnnotation::cases(),
            'false' => [],
            default => array_map(RequestedAnnotation::from(...), explode(',', $selection)),
        };
        $steps = ($options['steps'] ?? 'false') === 'true';
        $overview = ($options['overview'] ?? 'simplified') !== 'false';
        $format = $options['geometries'] ?? null;
        foreach ($routes as $i => $route) {
            $path = "{$name}[$i]";
            if ($overview) {
                self::geometry("$path.geometry", $route->geometry, $format);
            }
            foreach ($route->legs as $j => $leg) {
                $prefix = "$path.legs[$j]";
                if ($steps) {
                    if (!$leg->steps) {
                        self::invalid("$prefix.steps");
                    }
                    foreach ($leg->steps as $k => $step) {
                        // Binary arrival steps may consist of just the final point.
                        self::geometry("$prefix.steps[$k].geometry", $step->geometry, $format, 1);
                    }
                }
                if ($annotations && $leg->annotation === null) {
                    self::invalid("$prefix.annotation");
                }
                foreach ($annotations as $annotation) {
                    $key = $annotation->value;
                    if (empty($leg->annotation->$key)) {
                        self::invalid("$prefix.annotation.$key");
                    }
                }
            }
        }
    }

    private static function geometry(
        string $path,
        string|LineString|null $geometry,
        ?string $format,
        int $minimum = 2,
    ): void {
        if (
            $geometry === null || $geometry === ''
            || ($geometry instanceof LineString && count($geometry->coordinates) < $minimum)
            || ($format !== null && ($format === 'geojson') !== ($geometry instanceof LineString))
        ) {
            self::invalid($path);
        }
    }

    private static function table(TableRequest $request, TableResponse $result): void
    {
        $options = $request->options;
        $rows = self::size($options['sources'] ?? 'all', $request->coordinateCount);
        $cols = self::size($options['destinations'] ?? 'all', $request->coordinateCount);
        $annotations = explode(',', $options['annotations'] ?? 'duration');
        foreach (['duration' => $result->durations, 'distance' => $result->distances] as $name => $matrix) {
            $invalid = $matrix === null ? in_array($name, $annotations, true)
                : count($matrix) !== $rows || count($matrix[0]) !== $cols;
            if ($invalid) {
                self::invalid($name . 's');
            }
        }
        self::points('sources', $result->sources, $rows, self::skip($options));
        self::points('destinations', $result->destinations, $cols, self::skip($options));
    }

    private static function size(string $selection, int $total): int
    {
        return $selection === 'all' ? $total : substr_count($selection, ';') + 1;
    }

    /** @param array<string,string> $options */
    private static function skip(array $options): bool
    {
        return ($options['skip_waypoints'] ?? 'false') === 'true';
    }

    /** @param list<Waypoint|null>|null $points */
    private static function points(string $name, ?array $points, int $expected, bool $skip): void
    {
        if ($points === null ? !$skip : count($points) !== $expected) {
            self::invalid($name);
        }
    }

    private static function invalid(string $name): never
    {
        throw new MalformedResponseException(200, fieldPath: '$.' . $name);
    }
}

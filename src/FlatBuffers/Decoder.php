<?php

declare(strict_types=1);

namespace PhpOsrm\FlatBuffers;

use osrm\engine\api\fbresult\ManeuverType;
use osrm\engine\api\fbresult\Turn;
use PhpOsrm\Exception\ResponseException;
use PhpOsrm\ResponseFormat;
use stdClass;
use UnexpectedValueException;

/** @internal Map the shared FBResult envelope to the service's response document. */
final class Decoder
{
    public static function decode(#[\SensitiveParameter] string $body, int $status, string $service): stdClass
    {
        ResponseFormat::requireRuntime();
        // OSRM can reject the query before it selects an output format.
        if (str_starts_with(ltrim($body), '{')) {
            $error = json_decode($body);
            $code = $error instanceof stdClass ? ($error->code ?? null) : null;
            throw ResponseException::failure($status, $code);
        }
        try {
            $root = (new Reader($body))->read();
            if ($root->error || isset($root->code) || $status !== 200) {
                $error = $root->code ?? null;
                $code = $error instanceof stdClass ? ($error->code ?? null) : null;
                throw ResponseException::failure($status, $code);
            }
            return self::document($root, $service);
        } catch (ResponseException $error) {
            throw $error;
        } catch (\Throwable) {
            throw ResponseException::failure($status);
        }
    }

    private static function document(stdClass $root, string $service): stdClass
    {
        $data = (object) ['code' => 'Ok'];
        if (isset($root->data_version)) {
            $data->data_version = $root->data_version;
        }
        if (is_array($root->waypoints ?? null)) {
            $key = match ($service) {
                'table' => 'sources',
                'match' => 'tracepoints',
                default => 'waypoints',
            };
            $data->$key = array_map(static fn($p) => self::waypoint($p, $service), $root->waypoints);
        }
        if ($service === 'table' && ($root->table ?? null) instanceof stdClass) {
            self::matrices($root->table, $data);
        } elseif (is_array($root->routes ?? null)) {
            $key = match ($service) {
                'route' => 'routes',
                'trip' => 'trips',
                'match' => 'matchings',
                default => throw new UnexpectedValueException(),
            };
            foreach ($root->routes as $route) {
                if (!$route instanceof stdClass) {
                    throw new UnexpectedValueException();
                }
                if ($service !== 'match') {
                    unset($route->confidence);
                }
            }
            $data->$key = $root->routes;
        } elseif (isset($root->table)) {
            throw new UnexpectedValueException();
        }
        return $data;
    }

    private static function waypoint(mixed $point, string $service): ?stdClass
    {
        if (!$point instanceof stdClass) {
            throw new UnexpectedValueException();
        }
        if (!isset($point->location)) {
            if ($service === 'match') {
                return null;
            }
            throw new UnexpectedValueException();
        }
        if ($service !== 'match') {
            unset($point->matchings_index, $point->alternatives_count);
        }
        if ($service !== 'trip') {
            unset($point->trips_index);
        }
        if ($service !== 'match' && $service !== 'trip') {
            unset($point->waypoint_index);
        }
        return $point;
    }

    private static function matrices(stdClass $table, stdClass $data): void
    {
        $rows = $table->rows;
        $cols = $table->cols;
        if (!is_int($rows) || !is_int($cols) || $rows < 1 || $cols < 1) {
            throw new UnexpectedValueException();
        }
        foreach (['durations', 'distances'] as $name) {
            $cells = $table->$name ?? null;
            if (is_array($cells)) {
                if (count($cells) !== $rows * $cols) {
                    throw new UnexpectedValueException();
                }
                $data->$name = array_chunk($cells, $cols);
            }
        }
        if (is_array($table->destinations ?? null)) {
            $data->destinations = array_map(static fn($p) => self::waypoint($p, 'table'), $table->destinations);
        }
        if (is_array($table->fallback_speed_cells ?? null)) {
            if (count($table->fallback_speed_cells) % 2) {
                throw new UnexpectedValueException();
            }
            $data->fallback_speed_cells = array_chunk($table->fallback_speed_cells, 2);
        }
    }

    public static function normalize(string $name, stdClass $data): stdClass
    {
        if ($name === 'RouteObject' || $name === 'Step') {
            if (isset($data->polyline)) {
                $data->geometry = $data->polyline;
            } elseif (isset($data->coordinates)) {
                $data->geometry = (object) ['type' => 'LineString', 'coordinates' => $data->coordinates];
            }
            unset($data->polyline, $data->coordinates);
        }
        if ($name === 'Step') {
            $data->driving_side = $data->driving_side ? 'left' : 'right';
        } elseif ($name === 'Leg' && isset($data->annotations)) {
            $data->annotation = $data->annotations;
            unset($data->annotations);
        } elseif ($name === 'StepManeuver') {
            $data->bearing_before = self::bearing($data->bearing_before);
            $data->bearing_after = self::bearing($data->bearing_after);
            $data->type = self::label($data->type, true);
            if ($data->modifier === Turn::None) {
                unset($data->modifier);
            } else {
                $data->modifier = self::turn($data->modifier);
            }
            if ($data->exit === 0) {
                unset($data->exit);
            }
        } elseif ($name === 'Lane' && is_array($data->indications ?? null)) {
            $data->indications = array_map(self::turn(...), $data->indications);
        } elseif ($name === 'Intersection') {
            if (is_array($data->bearings ?? null)) {
                $data->bearings = array_map(self::bearing(...), $data->bearings);
            }
            foreach (['in', 'out'] as $key) {
                $field = $key . '_bearing';
                if ($data->$field !== 4294967295) {
                    $data->$key = $data->$field;
                }
                unset($data->$field);
            }
        }
        return $data;
    }

    private static function bearing(mixed $degrees): int
    {
        if (!is_int($degrees)) {
            throw new UnexpectedValueException();
        }
        // v6 rounds north to 360 in binary only. Leave other errors for Field.
        return $degrees === 360 ? 0 : $degrees;
    }

    private static function turn(mixed $value): string
    {
        return $value === Turn::UTurn ? 'uturn' : self::label($value);
    }

    private static function label(mixed $id, bool $maneuver = false): string
    {
        if (!is_int($id)) {
            throw new UnexpectedValueException();
        }
        try {
            $value = $maneuver ? ManeuverType::Name($id) : Turn::Name($id);
        } catch (\Exception) {
            return "unknown:$id";
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException();
        }
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', ' $0', $value));
    }
}

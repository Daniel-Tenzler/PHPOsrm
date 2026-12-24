# Responses and failures

The six typed methods target [OSRM v6.0.0](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md). See the [options matrix](core-api.md) and [consumer examples](../examples).

## Service results

Models live under `PhpOsrm\Response`. All lists and indices are zero-based. Coordinates are `[longitude, latitude]` in degrees. Distances are meters, durations seconds, speeds m/s and bearings degrees clockwise from true north. Weights are profile costs, not necessarily seconds. An omitted optional field becomes `null` unless noted. Empty lists remain empty.

| Method | Fields and ordering |
|---|---|
| `route` | `routes`: nonempty list of `Route`, recommended first, then alternatives. `waypoints`: snapped points in input order. |
| `nearest` | `waypoints`: up to `number` candidates, nearest first. `nodes` is the pair of adjacent OSM IDs when supplied. |
| `table` | `sources`, `destinations`: waypoints in requested subset order. `annotations` selects `durations`, `distances` or both. Each matrix is indexed `[source][destination]`; omitted matrices are null, **JSON null cells are unreachable**, and zero is a value. `fallbackSpeedCells` is the optional list of estimated `[row,column]` pairs for `fallbackSpeed`. |
| `match` | `matchings`: nonempty list of `Matching` routes in trace order, possibly split, each with `confidence` (0–1). `tracepoints` retains input order including null outliers. Each `Tracepoint` adds `matchings_index`, `alternatives_count` and `waypoint_index` within its matching (nullable for non-waypoint samples with explicit `waypoints`). |
| `trip` | `trips`: nonempty list of `Trip` routes. `waypoints` stays in **input** order. `TripWaypoint.trips_index` selects a trip and `waypoint_index` is the optimized stop position within that trip. |
| `tile` | `body`: MVT bytes, never decoded as route data. An empty successful tile can be valid. |

Non-tile envelopes also expose optional `dataVersion` (`data_version`). `skipWaypoints` can omit waypoint, tracepoint, source and destination lists, including all Nearest results. A `Waypoint` has snapped `location`, snap `distance`, optional `name`, `ref`, `hint` (ephemeral; see `generateHints`) and optional `nodes`. Node IDs are integers or decimal strings for large JSON integers. Integral scientific notation is converted only within safe integer precision; server rounding cannot be undone.

Typed client calls validate the request before accepting a live response or cache hit. Unless `skipWaypoints=true`, point lists are required; Nearest must return between one and `number` candidates (default one). Route, Match and Trip lists follow input cardinality. Route legs follow the selected waypoints; Trip stops account for the return leg. Table requires the selected matrices (default durations) with dimensions derived from the source and destination selections, even if waypoint metadata is skipped. Standalone response constructors cannot infer request options.

For Route (including alternatives), Trip and Match, the client requires an overview unless `overview=false`. With `steps=true`, every leg needs steps; their geometry is independent of the overview. Explicit GeoJSON versus encoded geometry selection is checked, but the SDK does not decode polyline strings to distinguish precision 5 from 6. A binary arrival step can contain just one position. `annotations=true` requires all six lists on every leg; a subset requires only the selected lists. Metadata is optional, and extra fields such as binary `nodes` are allowed.

Both structured formats require nonempty legs, confidence in `[0,1]`, valid tracepoint references, bearings in `[0,359]` and intersection indices within `bearings`. OSRM v6.0.0 can round north to 360 in binary maneuvers and intersections. The decoder maps exactly that value to zero; larger values are invalid. JSON already normalizes north. FlatBuffers scalar defaults may hide omissions: for example, an intermediate Match sample with explicit waypoints can report index zero instead of JSON null.

## Returning JSON

When forwarding an OSRM JSON result, encode `->data`. Encoding the entire response object includes both the decoded payload and the typed models, duplicating fields and changing the top-level structure.

```php
$result = $client->route(new \PhpOsrm\Request\RouteRequest($points));
$json = json_encode($result->data, JSON_THROW_ON_ERROR);
```

If your framework encodes JSON for you, pass `$result->data` directly (for example, `new JsonResponse($result->data)` in Symfony). For a custom response, select typed fields such as `$result->routes[0]->distance`. Tiles expose binary bytes through `->body`.

## Following a route

- `Route`, `Matching` and `Trip`: `distance`, `duration`, optional `weight`, `weight_name`, `geometry` and ordered `legs` between waypoints. `overview=false` omits route geometry. `geometries` selects an unchanged polyline/polyline6 string or a `LineString` with `type` and ordered `coordinates`.
- `Leg`: `distance`, `duration`, optional `weight`, `summary`, ordered `steps` (empty when disabled) and optional `annotation`.
- `Annotation`: `annotations` selects independent lists `distance`, `duration`, `weight`, `speed`, `nodes`, `datasources`. Segment values follow consecutive geometry positions, excluding turn costs; `nodes` follows OSM nodes, not user inputs. `datasources` indices refer to `metadata.datasource_names` when present.
- `Step`: `distance`, `duration`, optional `weight`, unsimplified `geometry`, `mode`, `driving_side`, `maneuver`, ordered `intersections` starting at that maneuver. Optional road text: `name`, `ref`, `pronunciation`, `destinations`, `exits`, `rotary_name`, `rotary_pronunciation`.
- `Maneuver`: `location`, `bearing_before`, `bearing_after`, `type`, optional `modifier` and `exit`.
- `Intersection`: `location`, `bearings`, corresponding boolean `entry` flags, optional `in` and `out` indices into both lists, optional road `classes` and left-to-right `lanes`. Each `Lane` has string `indications` and boolean `valid`.

These are readonly snapshots. Response and route `data` remain mutable `stdClass` escape hatches for existing consumers; editing them does not update typed fields. Use `data` for extra JSON keys, not for logging. Waypoints are no longer mutable `stdClass` values. Their property names and `array_column` access still work. Missing required structure such as legs or snapped coordinates now raises an exception. Unknown JSON labels remain strings; unknown binary turn/maneuver IDs become `unknown:<id>`. Additional fields do not invalidate a response.

**Binary limitations:** normalized `data` is not lossless. OSRM v6 writes unreachable table values as zero. Float32 rounding, uint32 annotation truncation, omitted strings and schema defaults (including Match confidence and intermediate waypoint indices of zero) can change results. Empty Match waypoint tables remain null at their original indices. See [format selection](configuration.md#optional-flatbuffers).

## Catching failures

All SDK exceptions implement `PhpOsrm\Exception\OsrmException`. Catch specific cases first as in [route.php](../examples/route.php).

- `ConfigurationException`: invalid endpoint, authentication setup, path or unavailable binary runtime. `ValidationException`: invalid typed request values before transport. `TransportException`: HTTP client failure.
- `ResponseException` retains HTTP `status`, nullable `osrmCode` and nullable `fieldPath`. HTTP 401/403 take precedence as `AuthenticationException`.
- `ApiException`: structured failures, including HTTP 200 errors, binary errors and JSON tile errors. `NoRoute`, `NoSegment`, `NoTable`, `NoMatch`, `NoTrips`, `TooBig` each map to the corresponding `…Exception`. `InvalidUrl`, `InvalidService`, `InvalidVersion`, `InvalidOptions`, `InvalidQuery`, `InvalidValue` and `NotImplemented` map to `InvalidRequestException`. Unknown codes remain available on `ApiException`.
- `MalformedResponseException`: missing or malformed success fields (for example `$.routes[0].legs[0].distance`), invalid JSON, corrupt binary, empty or HTML error responses. Wire corruption may have no field path.

Diagnostics omit server messages, codes, URLs and bodies. Treat `osrmCode`, transport causes, traces and raw documents as untrusted and potentially sensitive. The low-level `request()` deliberately returns the PSR-7 response even on HTTP errors.

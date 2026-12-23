# PHPOsrm

PHP 8.3+ SDK for an existing OSRM server. In development; install from a checkout with `composer install`. Run `composer check` for validation, style, static analysis and tests.

## Current API

```php
require 'vendor/autoload.php';

use PhpOsrm\ClientFactory;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\ValueObject\Coordinate;

$client = ClientFactory::create(baseUrl: 'http://localhost:5000');
$route = $client->route(new RouteRequest(coordinates: [
    Coordinate::fromLatLng(52.517037, 13.388860),
    Coordinate::fromLatLng(52.529407, 13.397634),
]));
echo $route->routes[0]->distance; // meters
```

See the [request coverage matrix](docs/core-api.md) for all options. Typed requests accept `Coordinate` lists or a `PhpOsrm\ValueObject\EncodedPolyline` (raw encoded string, precision 5 or 6). Use `null` to omit a parameter or leave a positional element blank. A profile string selects a URL path, **not** a new routing graph: the data and travel mode were prepared on the server.

Both formats expose [typed results and SDK exceptions](docs/responses.md). For example, with `steps: true`, read `$route->routes[0]->legs[0]->steps[0]->maneuver->type`. Waypoints and tracepoints are now readonly models with wire-name properties, not `stdClass`. Responses and routes retain the decoded `->data` for compatibility. JSON tables preserve `null` cells; tiles expose unchanged bytes as `->body`.

Catch `PhpOsrm\Exception\NoRouteException` for a disconnected route or `PhpOsrm\Exception\OsrmException` for all SDK errors. Existing `ResponseException` catches still cover API, authentication and malformed-response failures, including `status` and optional `osrmCode`. See the [route example](examples/route.php).

Run the [examples](examples) against a local Berlin dataset. Set `OSRM_BASE_URL` for another base URL (including a reverse proxy prefix); otherwise the examples use `http://localhost:5000`.

```sh
php examples/route.php
php examples/table.php
php examples/nearest.php
php examples/match.php
php examples/trip.php
php examples/tile.php
```

### Optional FlatBuffers

JSON is the default. For binary responses on Route, Table, Nearest, Match and Trip install `composer require "google/flatbuffers:^25.12.19"` on 64-bit little-endian PHP. Bindings are included; no compiler is needed. Tiles always return MVT.

```php
use PhpOsrm\ResponseFormat;

$client = ClientFactory::create(
    baseUrl: 'http://localhost:5000',
    responseFormat: ResponseFormat::FlatBuffers,
);
$binary = $client->route(new RouteRequest($points));
$json = $client->route(new RouteRequest($points, responseFormat: ResponseFormat::Json));
```

`$points` is a list of coordinates as above. Both calls return `RouteResponse`. Binary `data` is normalized, not a lossless copy of JSON. **Use JSON if you need to distinguish unreachable table cells from zero.** See [format differences, regeneration and measurements](docs/plans/02.5-flatbuffers.md). Run `php examples/flatbuffers.php` against the Berlin graph to compare.

### Low-level access

```php
$response = $client->request('route', 'driving', '13.388860,52.517037;13.397634,52.529407', [
    'overview' => 'false',
]);
echo $response->getBody();
```

Pass unencoded wire strings, longitude first. The low-level method returns a PSR-7 response including non-success HTTP statuses. Network failures throw `PhpOsrm\Exception\TransportException`. Its previous exception may contain request details; the SDK logger records only the service name.

Register the factory result as `PhpOsrm\Contract\ClientInterface` in your container. Guzzle defaults to 3 seconds to connect and 15 seconds total. Inject `httpClient:` (PSR-18) to control timeout policy and `requestFactory:` (PSR-17) to customize request creation.

`apiKey:` sets `X-API-Key`. Alternatively pass `authentication:` with `PhpOsrm\Authentication::bearer()`, `basic()`, `header()` or `query()`. Query credentials can appear in server access logs.

## Design decisions

- Working package name: `daniel-tenzler/php-osrm`. Licensed under the [MIT License](LICENSE).
- Target `ghcr.io/project-osrm/osrm-backend:v6.0.0` and its [HTTP reference](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md). The URL version is `v1`, independent of the backend release. All six examples passed against the [Berlin driving graph](tests/fixtures/berlin/README.md).
- `ClientInterface` uses one typed request per method. A `route(array|RouteRequest $coordinates)` shortcut would give request objects a misleading named argument and would not generalize to tiles.

```php
public function route(RouteRequest $request): RouteResponse;
public function table(TableRequest $request): TableResponse;
public function nearest(NearestRequest $request): NearestResponse;
public function match(MatchRequest $request): MatchResponse;
public function trip(TripRequest $request): TripResponse;
public function tile(TileRequest $request): TileResponse;
```

See the [roadmap](ROADMAP.md) for milestones.

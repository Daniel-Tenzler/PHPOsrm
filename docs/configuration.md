# Configuring PHPOsrm

[Documentation](README.md) · [Client](#client-configuration) · [FlatBuffers](#optional-flatbuffers) · [Caching and Redis](#optional-psr-16-caching) · [Raw HTTP](#low-level-access)

## Client configuration

Register the factory result as `PhpOsrm\Contract\ClientInterface` in your container. Guzzle defaults to 3 seconds to connect and 15 seconds total. Inject `httpClient:` (PSR-18) to control timeout policy and `requestFactory:` (PSR-17) to customize request creation.

`apiKey:` sets `X-API-Key`. Alternatively pass `authentication:` with `PhpOsrm\Authentication::bearer()`, `basic()`, `header()` or `query()`. Query credentials can appear in server access logs.

Use the server root, including any proxy prefix, without `/route/v1`, credentials, query or fragment. OSRM itself needs no key. For an authenticated proxy choose exactly one credential mechanism. Prefer HTTPS and keep tokens outside source control.

```php
use PhpOsrm\Authentication;
use PhpOsrm\ClientFactory;

$client = ClientFactory::create(
    baseUrl: 'https://router.example.org/maps',
    authentication: Authentication::bearer($token),
);
```

For custom names use `Authentication::header('X-Routing-Key', $key)` or `Authentication::query('key', $key)`. Basic auth takes a username and password. See [the executable DI and timeout example](../examples/injection.php).

## Requests and responses

See the [request coverage matrix](core-api.md) for all options. Typed requests accept `Coordinate` lists or a `PhpOsrm\ValueObject\EncodedPolyline` (raw encoded string, precision 5 or 6). Use `null` to omit a parameter or leave a positional element blank. A profile string selects a URL path, **not** a new routing graph: the data and travel mode were prepared on the server.

Both formats expose [typed results and SDK exceptions](responses.md). With `steps: true`, read `$route->routes[0]->legs[0]->steps[0]->maneuver->type`. Waypoints and tracepoints are readonly models with wire-name properties. Responses and routes retain the decoded `->data`. JSON tables preserve `null` cells; tiles expose unchanged bytes as `->body`.

Catch `PhpOsrm\Exception\NoRouteException` for a disconnected route or `PhpOsrm\Exception\OsrmException` for all SDK errors. `ResponseException` covers API, authentication and malformed-response failures, including `status` and optional `osrmCode`. See the [route example](../examples/route.php).

Run the [examples](../examples) against a local Berlin dataset. Set `OSRM_BASE_URL` for another base URL (including a reverse proxy prefix); otherwise the examples use `http://localhost:5000`.

```sh
php examples/route.php
php examples/table.php
php examples/nearest.php
php examples/match.php
php examples/trip.php
php examples/tile.php
```

## Optional FlatBuffers

JSON is the default. For binary responses on Route, Table, Nearest, Match and Trip, run `composer require "google/flatbuffers:^25.12.19 || ^26.0.0"` on 64-bit little-endian PHP. Bindings are included; no compiler is needed. Tiles always return MVT.

```php
use PhpOsrm\ClientFactory;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\ResponseFormat;

$client = ClientFactory::create(
    baseUrl: 'http://localhost:5000',
    responseFormat: ResponseFormat::FlatBuffers,
);
$binary = $client->route(new RouteRequest($points));
$json = $client->route(new RouteRequest($points, responseFormat: ResponseFormat::Json));
```

`$points` is a list of coordinates as in the [quickstart](../README.md). Both calls return `RouteResponse`. Binary `data` is normalized, not a lossless copy of JSON. **Use JSON if you need to distinguish unreachable table cells from zero.** See [format differences](responses.md#following-a-route). Run `php examples/flatbuffers.php` against the Berlin graph to compare.

## Optional PSR-16 caching

Pass any binary-safe PSR-16 v3 adapter. Only the interface is a runtime dependency. For a process-local test cache install `composer require "symfony/cache:^7.4"`; for Redis also install `composer require "predis/predis:^3"`.

```php
use PhpOsrm\ClientFactory;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Psr16Cache;

$pool = new ArrayAdapter();
// Or: $pool = new RedisAdapter(new Predis\Client('redis://127.0.0.1:6379'), 'osrm');
$client = ClientFactory::create(
    'http://localhost:5000',
    cache: new Psr16Cache($pool),
    cacheTtl: 300,
    serviceTtls: ['tile' => 3600, 'match' => 0],
    datasetRevision: 'berlin-2026-12',
    cacheScope: 'tenant-42:driving-access-v2',
);
```

No adapter means no caching. TTLs are seconds (default 300); a service override replaces the default. Zero bypasses reads and writes, negative values are invalid. Use the lowercase method names shown below. Low-level `request()` always goes to HTTP. Bump `datasetRevision` on graph changes; otherwise stale answers may be served until expiry. Changing TTL does not expire existing entries.

**Isolation:** SDK authentication bypasses caching unless you set a nonblank `cacheScope`. Choose a stable, non-secret scope per tenant, authorization grant and other response-varying context (including headers or credentials injected by custom transports, which the SDK cannot detect). Authorize before calling and rotate scope when permissions change: a hit does not contact the server. Never use tokens as scope. Keys digest the server/prefix, service, profile, ordered inputs, query options, format, revision and scope, not credential values.

Only successfully decoded and request-validated bodies are stored, with a checksum, not headers or PHP response objects. Hits run through the same checks. **Bodies can contain precise locations and hints.** Use trusted, access-controlled storage, appropriate retention and secure transport; hashing keys does not anonymize the data. Corrupt entries and adapter errors fall back to HTTP; failed writes preserve results. An injected PSR-3 logger receives service and operation only for reported failures. Logger failures cannot replace transport exceptions. Adapters that silently return misses cannot signal outages.

Use an endpoint that never echoes secrets. As a secondary precaution the SDK skips writes for known credential strings, including Bearer tokens, Basic payloads and decoded components, common URL encodings, and escaped JSON strings and keys. Short credentials can cause false positives. Opaque FlatBuffers and MVT bodies get byte matching only. Transformed, split or externally injected credentials may escape detection. Leave authenticated caching disabled if the endpoint or storage is not trusted. The v2 key namespace ignores older entries; expire or purge those separately.

Run [the cache example](../examples/cache.php) from a development checkout against Berlin (`php examples/cache.php`); set `OSRM_REDIS_URL=redis://127.0.0.1:6379` for Redis instead of memory. It checks JSON, FlatBuffers and MVT with a fresh namespace. For fixture-based integration set `OSRM_TEST_REDIS` to a disposable Redis URL and run `vendor/bin/phpunit --bootstrap vendor/autoload.php tests/CacheTest.php`.

## Low-level access

```php
$response = $client->request('route', 'driving', '13.388860,52.517037;13.397634,52.529407', [
    'overview' => 'false',
]);
echo $response->getBody();
```

Pass unencoded wire strings, longitude first. The low-level method returns a PSR-7 response including non-success HTTP statuses. Network failures throw `PhpOsrm\Exception\TransportException`. Its previous exception may contain request details; the SDK logger records only the service name.

## Client interface

- Target `ghcr.io/project-osrm/osrm-backend:v6.0.0` and its [HTTP reference](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md). The URL version is `v1`, independent of the backend release. All six examples were tested on a Berlin driving graph.
- `ClientInterface` uses one typed request per method. A `route(array|RouteRequest $coordinates)` shortcut would give request objects a misleading named argument and would not generalize to tiles.

```php
public function route(RouteRequest $request): RouteResponse;
public function table(TableRequest $request): TableResponse;
public function nearest(NearestRequest $request): NearestResponse;
public function match(MatchRequest $request): MatchResponse;
public function trip(TripRequest $request): TripResponse;
public function tile(TileRequest $request): TileResponse;
```

Run `composer check` for validation, style, static analysis and tests.

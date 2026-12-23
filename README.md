# PHPOsrm

PHP 8.3+ SDK for an existing OSRM server. In development; install from a checkout with `composer install`. Run `composer check` for validation, style, static analysis and tests.

## Current API

```php
require 'vendor/autoload.php';

use PhpOsrm\ClientFactory;

$client = ClientFactory::create(baseUrl: 'http://localhost:5000');
$response = $client->request('route', 'driving', '13.388860,52.517037;13.397634,52.529407', [
    'overview' => 'false',
]);
echo $response->getBody();
```

Pass unencoded wire strings, longitude first. The low-level method returns a PSR-7 response including non-success HTTP statuses. Network failures throw `PhpOsrm\Exception\TransportException`. Its previous exception may contain request details; the SDK logger records only the service name.

Register the factory result as `PhpOsrm\Contract\ClientInterface` in your container. Guzzle defaults to 3 seconds to connect and 15 seconds total. Inject `httpClient:` (PSR-18) to control timeout policy and `requestFactory:` (PSR-17) to customize request creation.

`apiKey:` sets `X-API-Key`. Alternatively pass `authentication:` with `PhpOsrm\Authentication::bearer()`, `basic()`, `header()` or `query()`. Query credentials can appear in server access logs.

## Design decisions

- Working package name: `daniel-tenzler/php-osrm`. License pending maintainer selection; Composer marks the package proprietary in the interim.
- Target `ghcr.io/project-osrm/osrm-backend:v6.0.0` and its [HTTP reference](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md). The URL version is `v1`, independent of the backend release. Live compatibility testing is pending.
- Phase 2 will add these signatures. A `route(array|RouteRequest $coordinates)` shortcut would give request objects a misleading named argument and would not generalize to tiles. Use one typed request per method instead.

```php
public function route(RouteRequest $request): RouteResponse;
public function table(TableRequest $request): TableResponse;
public function nearest(NearestRequest $request): NearestResponse;
public function match(MatchRequest $request): MatchResponse;
public function trip(TripRequest $request): TripResponse;
public function tile(TileRequest $request): TileResponse;
```

See the [roadmap](ROADMAP.md) for milestones.

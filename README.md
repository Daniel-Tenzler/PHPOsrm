# PHPOsrm

A typed PHP 8.3+ client for all six [OSRM](https://project-osrm.org/) services: Route, Table, Nearest, Match, Trip and Tile.

## Quickstart

From a checkout, run `composer install`. After publication, install with `composer require daniel-tenzler/php-osrm:^1.0`. This example needs an OSRM server with Berlin driving data.

```php
require 'vendor/autoload.php';

use PhpOsrm\ClientFactory;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\ValueObject\Coordinate;

$client = ClientFactory::create(baseUrl: 'http://localhost:5000', apiKey: getenv('OSRM_API_KEY') ?: null);
$points = [
    Coordinate::fromLatLng(52.517037, 13.388860),
    Coordinate::fromLatLng(52.529407, 13.397634),
];

try {
    $route = $client->route(new RouteRequest($points))->routes[0];
    printf("%.0f meters in %.0f seconds\n", $route->distance, $route->duration);
} catch (PhpOsrm\Exception\OsrmException $error) {
    echo $error->getMessage();
}
```

[Documentation](docs/README.md) · [Examples](examples) · [Changelog](CHANGELOG.md) · [MIT License](LICENSE)

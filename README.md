# PHPOsrm

A typed PHP 8.3+ client for all six [OSRM](https://project-osrm.org/) services: Route, Table, Nearest, Match, Trip and Tile.

## Quickstart

Run `composer install` from a checkout. This example needs a running OSRM server with Berlin driving data.

```php
require 'vendor/autoload.php';

use PhpOsrm\ClientFactory;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\ValueObject\Coordinate;

$client = ClientFactory::create(baseUrl: 'http://localhost:5000');
$points = [
    Coordinate::fromLatLng(52.517037, 13.388860),
    Coordinate::fromLatLng(52.529407, 13.397634),
];

$route = $client->route(new RouteRequest($points))->routes[0];
printf("%.0f meters in %.0f seconds\n", $route->distance, $route->duration);
```

[Documentation](docs/README.md) · [Examples](examples) · [Roadmap](ROADMAP.md) · [MIT License](LICENSE)

<?php

declare(strict_types=1);

use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\RouteRequest;

require __DIR__ . '/bootstrap.php';

$result = client()->route(new RouteRequest(berlin(), steps: true, geometries: Geometry::GeoJson));
printf("%.1f m in %.1f s\n", $result->routes[0]->distance, $result->routes[0]->duration);

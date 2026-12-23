<?php

declare(strict_types=1);

use PhpOsrm\Request\Geometry;
use PhpOsrm\Request\RouteRequest;
use PhpOsrm\Exception\NoRouteException;
use PhpOsrm\Exception\OsrmException;
use PhpOsrm\Response\LineString;

require __DIR__ . '/bootstrap.php';

try {
    $osrm = client();
    $request = new RouteRequest(berlin(), steps: true, geometries: Geometry::GeoJson, annotations: true);
    $result = $osrm->route($request);
    $route = $result->routes[0];
    printf("%.1f m in %.1f s\n", $route->distance, $route->duration);
    if ($route->geometry instanceof LineString) {
        printf("%d overview positions\n", count($route->geometry->coordinates));
    }
    foreach ($route->legs as $leg) {
        printf("%d annotated segments\n", count($leg->annotation->speed ?? []));
        foreach ($leg->steps as $step) {
            printf("%s (%d°) for %.1f m\n", $step->maneuver->type, $step->maneuver->bearing_after, $step->distance);
        }
    }
} catch (NoRouteException) {
    fwrite(STDERR, "No route connects these stops.\n");
    exit(1);
} catch (OsrmException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

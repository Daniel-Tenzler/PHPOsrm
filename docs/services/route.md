# Route

Visit two or more points in order. With defaults, OSRM returns a simplified encoded overview and no turn instructions.

```php
$result = $client->route(new RouteRequest($points));
$best = $result->routes[0];

$directions = $client->route(new RouteRequest(
    $points, steps: true, geometries: Geometry::GeoJson,
    overview: Overview::Full, annotations: [Annotation::Speed],
));
foreach ($directions->routes[0]->legs as $leg) {
    foreach ($leg->steps as $step) {
        echo $step->maneuver->type, ' ', $step->distance, " m\n";
    }
}
```

`alternatives` accepts a boolean or count; extra routes are not guaranteed. To pass through an intermediate point without splitting a leg, specify `waypoints` with the first and last indices and only the desired stops. `NoSegmentException` means snapping failed; `NoRouteException` means no connecting route was found.

[Options and defaults](../core-api.md) · [Route fields](../responses.md#following-a-route) · [Run it](../../examples/route.php)

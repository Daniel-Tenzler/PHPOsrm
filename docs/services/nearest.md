# Nearest

Snap exactly one point. The default is one candidate, ordered by snap distance.

```php
$nearest = $client->nearest(new NearestRequest([$points[0]]));
$candidates = $client->nearest(new NearestRequest([$points[0]], number: 3, radiuses: [50]));
foreach ($candidates->waypoints as $candidate) {
    [$longitude, $latitude] = $candidate->location;
    echo $candidate->distance, " m\n";
}
```

`number` is an upper bound. The radius is in meters. Catch `NoSegmentException` when no road meets the constraints. Leave `skipWaypoints` off to receive the candidates. Reuse hints only with the same graph.

[Options and defaults](../core-api.md) · [Waypoint fields](../responses.md) · [Run it](../../examples/nearest.php)

# Trip

Optimize the visit order for two or more stops. The default is a round trip with flexible endpoints. Use Route instead if the order is fixed.

```php
$loop = $client->trip(new TripRequest($points));
$open = $client->trip(new TripRequest(
    $points, roundtrip: false, source: Source::First, destination: Destination::Last,
));
foreach ($open->waypoints as $input => $stop) {
    $order[$stop->trips_index][$stop->waypoint_index] = $input;
}
```

For an open trip, fix at least one endpoint or expect `ValidationException`. Waypoints are returned in input order; sort the per-trip arrays by numeric key before visiting. `trips` holds the computed paths. The itinerary is not guaranteed optimal. Handle `NoTripsException` for disconnected stops.

[Options and defaults](../core-api.md) · [Trip fields](../responses.md) · [Run it](../../examples/trip.php)

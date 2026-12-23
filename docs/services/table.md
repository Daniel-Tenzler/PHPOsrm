# Table

Compare journeys without computing directions. By default all points are sources and destinations, with durations only.

```php
$all = $client->table(new TableRequest($points));
$outbound = $client->table(new TableRequest(
    $points, sources: [0], destinations: [1], annotations: TableAnnotation::Both,
));
$seconds = $outbound->durations[0][0];
$meters = $outbound->distances[0][0];
```

Matrix indices follow the selected order, so column zero here represents input point one. Use JSON for unreachable cells (`null`); binary zero is ambiguous. `fallbackSpeed` can fill cells with estimates; inspect `fallbackSpeedCells` and the [v6 unit caveat](../core-api.md#version-notes-and-outstanding-compatibility-work). Handle `NoTableException` for a failed calculation and `TooBigException` for server limits.

[Options and defaults](../core-api.md) · [Matrix fields](../responses.md) · [Run it](../../examples/table.php)

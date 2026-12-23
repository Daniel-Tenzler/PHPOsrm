# Match

Supply a chronological GPS trace of at least two points. For a realistic input, use `$trace` from the [Berlin example](../../examples/match.php), which contains four nearby samples.

```php
$basic = $client->match(new MatchRequest($trace));
$result = $client->match(new MatchRequest(
    $trace, timestamps: [0, 5, 10, 15], radiuses: [20, 20, 20, 20], gaps: Gaps::Ignore,
));
foreach ($result->tracepoints as $index => $sample) {
    if ($sample !== null) {
        $path = $result->matchings[$sample->matchings_index];
    }
}
```

Timestamps are nondecreasing Unix seconds. Radiuses are GPS standard deviations in meters (default 5). By default gaps may split a trace. Keep `null` outliers in place to preserve input indices. A split is incompatible with explicit `waypoints`. Use JSON for confidence. Handle `NoMatchException` when there is no plausible path.

[Options and defaults](../core-api.md) · [Matching fields](../responses.md) · [Run it](../../examples/match.php)

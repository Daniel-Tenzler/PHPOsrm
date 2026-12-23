# Tile

Fetch one Mapbox Vector Tile (MVT) containing OSRM routing data. Supply XYZ tile coordinates, not longitude and latitude. All three integers are required. Zoom is 12–19; x and y range from zero through `2^z - 1`.

```php
$tile = $client->tile(new TileRequest(x: 4400, y: 2686, z: 13));
echo strlen($tile->body);

$raw = $client->request('tile', 'driving', 'tile(4400,2686,13).mvt');
$same = $raw->getStatusCode() === 200 && (string) $raw->getBody() === $tile->body;
```

`body` contains binary bytes even when FlatBuffers is enabled. An empty tile can be valid. The typed call validates coordinates (`ValidationException`) and maps server failures to `ResponseException` subclasses. Raw HTTP returns the status and bypasses caching.

[Options and defaults](../core-api.md) · [Error mapping](../responses.md#catching-failures) · [Run it](../../examples/tile.php)

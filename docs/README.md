# PHPOsrm documentation

Start with the [first route](../README.md) or [install from a checkout](installation.md). The SDK connects to an existing OSRM server. It doesn't download maps or run a routing engine.

| I want to… | Service | Runnable example |
|---|---|---|
| Visit stops in a fixed order | [Route](services/route.md) | [route.php](../examples/route.php) |
| Compare travel times or distances | [Table](services/table.md) | [table.php](../examples/table.php) |
| Snap one location to the road network | [Nearest](services/nearest.md) | [nearest.php](../examples/nearest.php) |
| Reconstruct a journey from GPS samples | [Match](services/match.md) | [match.php](../examples/match.php) |
| Choose a visit order | [Trip](services/trip.md) | [trip.php](../examples/trip.php) |
| Inspect the routing graph on a map | [Tile](services/tile.md) | [tile.php](../examples/tile.php) |

Service snippets assume `$client` and `$points` from the quickstart. Import request classes and enums from `PhpOsrm\Request`. The runnable examples include imports and use Berlin coordinates.

## Guides

- [Authentication, HTTP and dependency injection](configuration.md) · [Raw HTTP](configuration.md#low-level-access)
- [Every request option and default](core-api.md) · [Typed results](responses.md) · [Exceptions](responses.md#catching-failures)
- [Redis, TTLs and cache isolation](configuration.md#optional-psr-16-caching) · [FlatBuffers](configuration.md#optional-flatbuffers)
- [Troubleshooting](troubleshooting.md) · [API stability and support](compatibility.md) · [Security](../SECURITY.md)

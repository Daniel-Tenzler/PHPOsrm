# Changelog

## Unreleased — 1.0.0 candidate

Initial release of PHPOsrm for PHP 8.3+ and OSRM HTTP v1, tested with backend v6.0.0.

- Route, Table, Nearest, Match, Trip and Tile with typed requests, validated response models, service exceptions and raw PSR-7 access.
- URL-only factory with Guzzle, injectable PSR-18 transport and PSR-17 request factory, authentication and optional PSR-3 diagnostics.
- JSON by default, optional FlatBuffers for five services, and binary MVT tiles.
- Optional PSR-16 caching with per-service expiry, authorization scopes and dataset revisions.
- Clearer coordinate-count errors and guidance on [returning JSON](docs/responses.md#returning-json) and [troubleshooting HTTPS](docs/troubleshooting.md).

Use JSON for unreachable matrix cells and Match confidence. Review [binary limitations](docs/responses.md) and [compatibility policy](docs/compatibility.md) before adopting the package.

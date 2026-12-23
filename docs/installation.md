# Installation

Use PHP 8.3+ and Composer 2. During development, run `composer install` from the repository root, then `php examples/route.php`. Checkout examples use Berlin driving data at `http://localhost:5000`. Set `OSRM_BASE_URL` to override the example endpoint. In an application pass the URL directly to `ClientFactory::create()`.

Once v1.0 is published, run `composer require "daniel-tenzler/php-osrm:^1.0"` in your application and load `vendor/autoload.php`. No framework, Redis server or FlatBuffers compiler is required. See the [quickstart](../README.md).

## Compatibility

| Component | Target |
|---|---|
| PHP | `^8.3`; CI matrix 8.3–8.6, local release checks on 8.4 |
| Server | OSRM backend v6.0.0, HTTP `v1`, tested with Berlin and a synthetic MLD driving graph |
| Client | Guzzle by default; injectable PSR-18 client and PSR-17 request factory |
| Optional features | [Binary-safe PSR-16 v3 storage](configuration.md#optional-psr-16-caching), [FlatBuffers on 64-bit little-endian PHP](configuration.md#optional-flatbuffers) |

The server controls map coverage, transport mode and maximum request sizes. Setting `profile: 'cycling'` only changes the URL. Point the client at a graph prepared for cycling. See the [version notes](core-api.md#version-notes-and-outstanding-compatibility-work).

Use `Coordinate::fromLatLng(latitude, longitude)` for GPS-style input or `Coordinate::fromLngLat(longitude, latitude)` for GeoJSON order. Response coordinates are longitude first, distances in meters and times in seconds.

# Checking a release candidate

From the repository root use 64-bit little-endian PHP 8.3–8.6 with PHPUnit's extensions, current Composer 2 and Docker Compose v2 or newer (Linux containers, local daemon). Enable PHP `zip` on Windows: some 7-Zip versions reject links in the FlatBuffers development archive and Composer needs ZipArchive to fall back. No public router, Berlin data, external Redis or API key is needed. First use downloads packages and images.

```sh
composer install
composer audit
composer check
composer integration
composer consumer
composer dist-check
XDEBUG_MODE=coverage composer coverage
```

`composer dist-check` uses `git archive HEAD` and a temporary Composer ZIP repository. Run it from a checkout containing the candidate commit with Git and ZIP support available to Composer. Unlike `composer consumer`, it does not include uncommitted changes. It verifies the installed package version, license notices, generated bindings, docs, example and development exclusions. See the [release runbook](release.md) for clean-checkout and publishing steps.

`composer consumer` needs Composer on PATH. It creates a disposable path-repository project, installs with `--no-dev`, hydrates a stubbed JSON response and checks that binary selection reports the missing runtime. Run it before installing development dependencies to reproduce CI. `composer coverage` needs Xdebug coverage mode (PowerShell: `$env:XDEBUG_MODE='coverage'`) or PCOV. PHPUnit measures the offline suite against **all handwritten `src/` files**, excluding generated bindings, examples and tests. The CI release-checks job publishes `.phpunit.cache/clover.xml` and fails for missing metrics, zero executable lines or less than 80% line coverage.

`composer check` runs strict validation, PSR-12, maximum-level PHPStan and the fast, offline suite (`composer test` for PHPUnit alone). Leave `OSRM_TEST_REDIS` unset for memory-only checks. `composer integration` starts an isolated graph and Redis, then runs the full suite including live tests and the cache suite against Redis. To reproduce CI in disposable checkouts, replace install with `composer update --prefer-stable --prefer-lowest` or `composer update --prefer-stable`. The library does not commit a lockfile; lowest means the lowest **resolvable** versions under Composer's security policy.

## Graph and lifecycle

[roads.osm](../tests/integration/roads.osm) is an original synthetic OSM XML map by PHPOsrm contributors, dedicated under [CC0 1.0](https://creativecommons.org/publicdomain/zero/1.0/). It contains no third-party map data. SHA-256 (LF): `ad32f0af1d9140c9f139be82b479ee4e8b13c23f999702d853a06efdda6d86b8`. The [runner](../tests/integration/run.php) verifies this before startup. The [Compose file](../tests/integration/compose.yaml) pins both images by digest and contains the exact extraction, partition, customization and MLD serving commands. The car profile and small-component threshold keep Island independently snappable.

Main runs east from 1.001,1.001 and connects to Loop. The trace at longitude 1.0012, 1.002 and 1.0028 (latitude 1.001) spans about 178 m. Island at 1.022,1.001 is disconnected. [LiveTest](../tests/integration/LiveTest.php) checks distances with tolerances, duration consistency, matching, trip, nearest, tile bytes, Redis writes, `NoRoute`, JSON null cells and fallback timing. See [fallback units and binary limits](core-api.md#version-notes-and-outstanding-compatibility-work).

Each invocation selects a random Compose project and ephemeral loopback ports. Readiness requires a successful nearest response and Redis PONG within about 45 seconds. The runner prints logs on failure and runs `down -v` on normal success or failure. After forced termination use the **exact cleanup command printed at startup**. Never prune global volumes. Do not mount real data or supply secrets: container logs can contain URLs.

## Compatibility and privacy review

- Compared the [request matrix](core-api.md) with the [v6.0.0 HTTP reference](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md). All six GET services and documented option groups have typed coverage; `ServiceTest` checks serialization, not every combination on a live graph. No promise of other backends, profiles, server limits or lossless FlatBuffers. Examples using Berlin are not CI prerequisites.
- Preserve `ClientFactory::create` named parameters, the six typed `ClientInterface` methods and raw `request()` status semantics. `ResponseTest`, `ClientTest` and `FlatBuffersTest` use stubs for malformed payloads, proxies, authentication, transport timeouts and [exception mappings](responses.md). `CacheTest` checks isolation, expiry, corrupt entries, failed reads/writes and sanitized logs.
- Runtime dependencies remain Guzzle, PSR-7 and PSR interfaces. FlatBuffers is optional; Predis, Symfony Cache and tooling are development dependencies. PSR-17 1.1 avoids implicit-nullable deprecations on PHP 8.4+. PHPStan 2.4.1 avoids incorrect flow diagnostics seen with 2.1.0.
- Prefer HTTPS and header auth. SDK log contexts omit locations and credentials; raw exceptions, previous causes, server-controlled codes, debug dumps, URLs, hints and cache bodies are not safe to log. Keep injected transports and storage trusted. Follow the [cache scope and retention guidance](configuration.md#optional-psr-16-caching).
- Before tagging, require all [CI matrix jobs](../.github/workflows/ci.yml) green on the candidate and complete the [release checks](release.md). Local runs do not establish remote compatibility.

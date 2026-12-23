# Public API and support

Starting with 1.0.0, releases follow [Semantic Versioning](https://semver.org/). Patch releases correct defects, minor releases add compatible functionality, and major releases may break consumer code. Use `^1.0` to accept compatible updates. Fixes and security updates target the latest minor of the current stable major. Development branches have no compatibility guarantee.

## What stays stable in 1.x

- `PhpOsrm\ClientFactory::create`, `Authentication` factory methods, `Contract\ClientInterface` (including `request()`), `ResponseFormat`, request constructors and enums, and `ValueObject` constructors and factories. Named parameters, existing positional order, types, enum values and documented SDK defaults are part of this contract. No new required interface methods in 1.x.
- Documented response properties, units, ordering, nullable semantics and exception hierarchy, including `OsrmException`, `ResponseException` and its diagnostic properties. Catch the common interface after specific types. New fields, optional parameters, cases and error subtypes may be added; handle unknown values.
- JSON by default, tiles as MVT, opt-in caching, and raw HTTP status passthrough. See [supported environments](installation.md#compatibility) and [format differences](responses.md).

Use the factory and consume response models through the interface. The concrete client's wiring, internal configuration, decoder and hydration helpers, generated bindings, model constructors, request serialization details, exception text, undocumented raw `data` keys, cache keys and cache entry encoding are implementation details. Do not persist serialized PHP models across versions. Upstream routing decisions and map data can change independently.

Deprecations will name a replacement in the changelog and PHPDoc before removal in a later major. Fixes may reject previously accepted invalid input or malformed responses. Security-sensitive changes will include migration guidance.

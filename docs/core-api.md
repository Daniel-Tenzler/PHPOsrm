# Request coverage · OSRM v6.0.0

[Pinned HTTP reference](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/docs/http.md) · [Service guides](README.md) · [Responses](responses.md)

`ClientInterface` sends GET requests to `{base}/{service}/v1/{profile}/{path}`. Here **JSON** means Route, Nearest, Table, Match and Trip. **Paths** means Route, Match and Trip. PHP named parameters are camelCase versions of wire names; enums live under `PhpOsrm\Request`. Optional `null` means **omit** (server behavior below); `false`, zero and explicit defaults are sent. Examples show decoded wire strings for legibility; `testRoute` etc. assert the actual percent-encoded request targets, `testDefaults` checks omission and `testValidation` covers invalid inputs.

| Service | Option | PHP type / constraints | Default when absent | Wire example | Test (`test…`) |
|---|---|---|---|---|---|
| All | profile | ASCII letters, digits, `_`, `-`, `.`, `~`, `:`; not `.` or `..` | SDK inserts `driving` | `car.v2~region:fast` | PrecisionAndCustomProfile, InvalidProfileNeverSent |
| JSON | coordinates | list of Coordinate; finite longitude ±180 then latitude ±90; ≥2, exactly 1 for Nearest | required | `13.4,52.5;13.41,52.51` | Route, Nearest |
| JSON | coordinates (encoded) | EncodedPolyline; precision 5 or 6, same counts | alternative input | `polyline(??AA)` or `polyline6(??AABB)` | Defaults, Table, Match |
| JSON | responseFormat | `PhpOsrm\ResponseFormat` on factory or request; request wins | JSON (no suffix) | `.flatbuffers` | Defaults, FlatBuffersTest |
| JSON | bearings | positional Bearing list; integer heading 0–360, range 0–180 | unrestricted | `;360,180;` | Route |
| JSON | radiuses | positional finite nonnegative numbers (m) or Radius::Unlimited except Match | unlimited except Match | `0;;unlimited` | Route |
| JSON | hints | positional strings from a prior response; see version notes | no reuse | `;;` | Route |
| JSON | generate_hints | bool | true | `false` | Route |
| JSON | approaches | positional Approach list: curb, opposite, unrestricted | unrestricted | `curb;;opposite` | Route |
| JSON | exclude | nonempty list of profile class names or `none` | none | `toll,motorway` | Route |
| JSON | snapping | Snapping: default, any | default | `any` | Route |
| JSON | skip_waypoints | bool | false | `true` | Route |
| Paths | steps | bool | false | `true` | Route, Match, Trip |
| Paths | geometries | Geometry: polyline, polyline6, geojson | polyline | `geojson` | Route, Match, Trip |
| Paths | overview | Overview: simplified, full, None (`false`) | simplified | `full` | Route, Match, Trip |
| Paths | annotations | bool or nonempty Annotation list: nodes, distance, duration, datasources, weight, speed | false | `nodes,speed` | Route, Defaults, Match, Trip |
| Route | alternatives | bool or unsigned integer count | false | `2` | Route, Defaults |
| Route | continue_straight | bool or Straight::Default | profile-dependent | `false` | Route, Defaults |
| Route, Match | waypoints | strictly increasing input indices including both ends | all | `0;2` | Route, Match |
| Table | sources | Subset::All or nonempty list of input indices | all | `0` | Table |
| Table | destinations | Subset::All or nonempty list of input indices | all | `1;2` | Table |
| Table | annotations | TableAnnotation: Duration, Distance, Both | duration | `duration,distance` | Table |
| Table | fallback_speed | positive finite float (raw wire value; see below) | unreachable cells null | `5` | Table, LiveTest |
| Table | fallback_coordinate | FallbackCoordinate: input or snapped; used with fallback speed | input | `snapped` | Table |
| Table | scale_factor | positive finite float; applies to durations | no scaling | `1.5` | Table |
| Nearest | number | positive integer | 1 | `2` | Nearest |
| Match | timestamps | Unix seconds, unsigned integers, nondecreasing; one per input | no timing | `1;1;3` | Match |
| Match | radiuses | positional nonnegative finite GPS standard deviations (m) | 5 m | `1.5;;3;4;5` | Match |
| Match | gaps | Gaps: split or ignore | split | `ignore` | Match |
| Match | tidy | bool | false | `false` | Match |
| Trip | roundtrip | bool; false requires first or last fixed | true | `false` | Trip, Validation |
| Trip | source | Source: any or first | any | `first` | Trip |
| Trip | destination | Destination: any or last | any | `any` | Trip |
| Tile | x, y, z | integers, 12 ≤ z ≤ 19; 0 ≤ x,y < 2^z | all required | `tile(0,4095,12).mvt` | Tile, Validation |

Lists use consecutive zero-based keys. Positional lists require one item per input and allow `null` placeholders, including first and last. Input indices are zero-based and less than the number of points. Table row and column order follows sources and destinations. Match tracepoints retain unmatched `null`s. Trip `waypoint_index` gives visit order, not original input order.

## Version notes and outstanding compatibility work

- **Fallback units:** [v6.0.0 table.cpp](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/src/engine/plugins/table.cpp) divides metres by `fallback_speed` into deciseconds. The SDK sends the value unchanged. On the pinned graph `10` yields about 23.1 seconds for 2.31 km, not 231 seconds. For 10 m/s pass `1` on this backend; recheck when upgrading.

- The [v6 grammar](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/include/server/api/base_parameters_grammar.hpp) accepts alphanumeric exclusion classes. [Segment hints](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/include/engine/hint.hpp) are 112-character URL-safe base64 blocks; reuse only hints from the same prepared data. The older example strings in the HTTP document are not a length specification.
- [Match](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/src/engine/plugins/match.cpp) allows equal timestamps. A trace that splits cannot also use explicit waypoints. The server decides whether a split occurs. [Tile validation](https://github.com/Project-OSRM/osrm-backend/blob/v6.0.0/include/engine/api/tile_parameters.hpp) sets an upper zoom bound not mentioned in the HTTP description.
- Prepared profile, dataset, enabled features, CH/MLD capabilities, maximum points, candidate counts and actual availability of alternatives belong to the deployment. The SDK does not predict those limits.
- Coordinates, numeric radiuses, fallback speed and scale factor use plain round-trip decimal strings independent of locale, `precision` and `serialize_precision`. Signed zero becomes `0`. Server-side rounding and coordinate resolution still apply.
- **Representation:** All rows marked JSON also apply to [optional FlatBuffers](configuration.md#optional-flatbuffers). The binary schema loses some precision and cannot distinguish unreachable cells from zero. The low-level `request()` accepts an explicit `.flatbuffers` payload suffix for raw bytes regardless of factory settings.
- **Live verification:** All six examples passed against OSRM v6.0.0. The tile example compared two live responses byte for byte.

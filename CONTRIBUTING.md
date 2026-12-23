# Contributing

Start from a branch of `main`. Use PHP 8.3+, current Composer 2 and Docker Compose. See [local checks](docs/quality.md).

1. Reproduce the issue with synthetic inputs. Include a regression test for behavior changes.
2. Keep strict types and PSR-12 style. Preserve [named arguments and the public contract](docs/compatibility.md). Follow the [binding generation instructions](#regenerating-flatbuffers-bindings) when changing generated classes.
3. Update the relevant page under `docs/`, example and changelog. Keep the root README a short quickstart.
4. Run `composer install`, `composer check`, `composer integration` and `composer consumer`. Run `composer dist-check` on the committed candidate. Include versions, results and any skipped checks in the PR.

For private reports follow [SECURITY.md](SECURITY.md). Maintainers: see the [release runbook](docs/release.md).

## Regenerating FlatBuffers bindings

Use the [OSRM v6.0.0 schemas](schemas) with [flatc 25.12.19](https://github.com/google/flatbuffers/releases/tag/v25.12.19). From the repository root:

```sh
flatc --version
flatc --php --gen-all -o generated schemas/fbresult.fbs
php schemas/fields.php
composer dump-autoload
composer check
git diff -- generated
```

Keep the [OSRM](schemas/LICENSE.TXT) and [FlatBuffers](generated/LICENSE) license notices. On upgrades, review the field index, scalar widths, enum mappings and fixtures together.

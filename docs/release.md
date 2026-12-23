# Maintainer release runbook

## 6A · Candidate verification

1. Confirm ownership of the intended GitHub repository and Packagist vendor `daniel-tenzler`. Check the package spelling and availability on Packagist. A public 404 is not a reservation. Set `homepage` and `support.source`, `support.issues`, `support.docs` in Composer metadata using the confirmed repository URL. Enable issues, private vulnerability reporting and Actions. Require the PHP checks before merging.
2. Confirm `git status --short` includes intended additions, especially user guides, GitHub templates and release checks. Review the [public API contract](compatibility.md), changelog, license files and [distribution rules](../.gitattributes). Commit all candidate files. Do not include vendor, credentials or local map data.
3. Use a fresh clone of the exact candidate. Run the [quality checks](quality.md) with current Composer 2. Run `composer dist-check` with Git and ZIP support. It exports **HEAD**, installs the ZIP through a temporary Composer package repository with a simulated 1.0.0 version, checks licensing and exclusions, and tests authenticated JSON and missing binary runtime handling. It never uses Packagist for the SDK.
4. Inspect the distribution manually with `git archive --format=zip -o ../php-osrm.zip HEAD`. Check the six Berlin examples from a consumer with the SDK installed, then add optional dependencies to test Redis and FlatBuffers. Ensure the CI matrix, audits, integration, coverage and consumer jobs are green on the exact candidate SHA.

## 6B · Publication only

1. Confirm approval and release date. Date the changelog heading, replace the prepublication wording in the README and installation guide, and verify CI on the final commit. Never set `version` manually in `composer.json`.
2. Register the confirmed repository on Packagist and configure automatic GitHub updates. Confirm the vendor, maintainer and source URL before publishing.
3. Tag the verified SHA with `git tag -a v1.0.0 <sha> -m "PHPOsrm 1.0.0"` and push that tag explicitly. Create the GitHub release using the notes below. Confirm Packagist displays the intended tag and source commit.
4. In a new empty directory without repository overrides run `composer require "daniel-tenzler/php-osrm:^1.0" --prefer-dist`, `composer show daniel-tenzler/php-osrm` and `composer audit`. Check the exact commit, no required Redis/framework/binary runtime, and run the README and an authenticated request against a controlled endpoint. If anything fails, investigate before announcing; never move a published tag.

## Draft GitHub release notes · PHPOsrm 1.0.0

PHPOsrm brings all six OSRM services to PHP 8.3+ with typed requests, validated responses and service-specific exceptions. Start with `composer require "daniel-tenzler/php-osrm:^1.0"` and the README route example. Supply the URL of your own routing server; no framework or Redis installation is required.

The default client uses Guzzle and JSON. Inject PSR-18 transport, enable PSR-16 caching, or opt into FlatBuffers. Tiles retain their original MVT bytes. Tested against OSRM v6.0.0. Prefer JSON when unreachable matrix cells, precision or Match confidence matter. See `docs/README.md` for service examples, configuration and limitations.

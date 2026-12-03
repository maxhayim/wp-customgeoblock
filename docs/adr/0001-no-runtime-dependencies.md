# ADR 0001 — No runtime dependencies; pure-PHP database readers

**Status:** accepted (0.1.0)

## Context
Geolocation plugins usually bundle `maxmind-db/reader` and `ip2location-php` via Composer. Several plugins shipping different versions of the same library under the same namespace cause fatal errors, and the spec requires no mandatory commercial dependencies and no CDNs.

## Decision
Implement minimal readers for the MaxMind DB format and IP2Location BIN format inside `CustomGeoBlock\Geolocation`. Composer is used only for development tools. The plugin has its own PSR-4 autoloader.

## Consequences
- No dependency conflicts; ZIP installs anywhere.
- We own correctness of two binary parsers. Unit tests run the MaxMind reader against MaxMind's public test databases and the IP2Location reader against a synthetic BIN file written by the test suite; a test against a real IP2Location LITE file is still missing.
- Lookups are slower than the C extension; mitigated by lazy resolution and object caching.

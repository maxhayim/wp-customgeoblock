# Contributing to CustomGeoBlock

Thanks for helping. This project is GPL-3.0-or-later; by contributing you agree
your contribution is licensed the same way.

## Development setup

Requirements: PHP 7.4+ (8.3 recommended), Composer, Node.js 18+.

```sh
composer install                # dev tools only; the plugin has no runtime dependencies
scripts/fetch-test-fixtures.sh  # MaxMind's public test databases (not committed)
composer test                   # PHPUnit unit tests
composer lint                   # PHPCS: WordPress Coding Standards + PHP 7.4 compatibility
composer analyse                # PHPStan level 5
```

End-to-end tests run against WordPress Playground (no Docker or MySQL needed):

```sh
cd tests/e2e
npm ci
./serve.sh 8.3 9400 &           # PHP version, port
node run.mjs                    # BASE=http://127.0.0.1:9400 by default
```

## Ground rules

- **Never** enable restrictive behaviour by default. New rule types, examples and
  imports must arrive disabled.
- **Never** add noindex anywhere except on the page the administrator configured.
- Do not bundle third-party geolocation databases or add runtime calls to
  external services, CDNs, Google Fonts or Google APIs.
- Escape late, sanitise early, check capabilities and nonces on every write.
- Visitor-facing strings must be translatable (`customgeoblock` text domain).
- Add or update tests for behaviour changes, and update `CHANGELOG.md`.

## Pull requests

1. Branch from `main`.
2. Keep changes focused; describe the user-visible effect.
3. Make sure `composer test`, `composer lint` and `composer analyse` pass.
4. For SEO, caching or redirect changes, run the e2e suite and say so in the PR.

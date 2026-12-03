# Test results — 0.1.0

Only runs that were actually executed are listed. Anything not listed here has **not** been run.

## Executed (2026-12-02 / 2026-12-03, macOS, local)

| Check | Environment | Result |
| --- | --- | --- |
| PHPUnit unit suite | PHP 8.6.0 CLI, PHPUnit 9.6.39 | **OK — 47 tests, 194 assertions** (RuleEngine, Language, IpResolver, IpUtils, GeoDatabase against MaxMind's public test databases) |
| PHP syntax lint | PHP 8.6.0, every plugin PHP file | no errors |
| PHPCS (WordPress + PHPCompatibilityWP, testVersion 7.4-) | `phpcs.xml.dist` | exit 0, no findings |
| PHPStan level 5 (phpVersion 70400) | `phpstan.neon.dist` | No errors |
| Version consistency | `scripts/check-version.sh` | 0.1.0 consistent (header, constant, readme.txt, CHANGELOG, POT) |
| **End-to-end suite** `tests/e2e/run.mjs` | Playground CLI 3.1.67, **WordPress 7.1.5, PHP 8.3** | **20 passed, 0 failed** |
| **End-to-end suite** `tests/e2e/run.mjs` | Playground CLI 3.1.67, **WordPress 7.1.5, PHP 7.4** | **20 passed, 0 failed** |
| Admin smoke test | WordPress 7.1.5, PHP 8.3 and PHP 7.4 | all 16 admin screens and a simulator run return 200 and contain the plugin's UI; no PHP error text in the HTML; `debug.log` empty afterwards |
| Page editor meta box | WordPress 7.1.5 block editor, PHP 7.4 and 8.3 | renders (checked in HTML on 7.4, visually on 8.3) |
| Screenshots | WordPress 7.1.5, PHP 8.3, Chrome | 6 screenshots captured from the running site (`docs/screenshots/`, `.wordpress-org/`) |
| Build | `scripts/build.sh` | ZIP built repeatedly with identical SHA-256 (reproducible); 133 files, all under `customgeoblock/`, no tests, dev files or databases |
| Workflow YAML | `.github/workflows/*.yml` | parses |

## GitHub Actions (2026-12-03, commit 9938513)

| Job | Result |
| --- | --- |
| Unit tests, PHP 7.4 / 8.0 / 8.1 / 8.2 / 8.3 / 8.4 | all passed |
| Coding standards and static analysis | passed |
| End-to-end, WordPress Playground, PHP 7.4 and 8.3 | passed |
| Plugin ZIP build and layout checks | passed |

The first CI run (commit 2830d50) failed to install dev dependencies because `composer.lock` had been resolved on PHP 8.6; fixed by pinning Composer's platform to PHP 7.4.

### What the e2e suite covers

0 `debug.log` captures a deliberate notice (so test 19 is meaningful) · 1–2 Chinese visitor (country CN; or Chinese browser language from the US) → 302 `/zh-cn/` · 3 redirect is `private, no-store` with no noindex · 4 no loop on `/zh-cn/` · 5 `/zh-cn/` has `noindex, follow` meta and `X-Robots-Tag` · 6 homepage indexable for Googlebot and other visitors · 7 crawler without Accept-Language not redirected · 8 `/zh-cn/` excluded from the core sitemap, other pages listed · 9 robots.txt, sitemap index, wp-login.php untouched · 10 REST untouched · 11 "original site" choice disables the redirect · 12 POST not redirected · 13 `CF-IPCountry` from an untrusted peer ignored · 14 emergency switch · 15 conditional maintenance 503 + `Retry-After: 600`, no noindex, scoped · 16 same-URL replacement keeps the original canonical, no noindex leak · 17 451 block · 18 every example stored disabled · 19 no PHP errors / warnings / notices / deprecations from the plugin in `debug.log`.

Country is simulated with `CF-IPCountry`; the test scenario treats loopback as a Cloudflare edge. Real geolocation databases were not used.

## Bugs found and fixed during these runs

- Dashboard and statistics showed raw rule IDs (including deleted rules) instead of rule names — fixed (`Views::metric()`).
- Page meta box *Language* field too narrow to show its placeholder — widened.

## Not yet executed

| Check | Status |
| --- | --- |
| Multisite | not run |
| Cache and SEO plugin integrations | not run — see [../compatibility.md](../compatibility.md) |
| Real MaxMind / IP2Location downloads | not run (no credentials used) |
| Accessibility audit (screen reader, axe) | not run |

## Reproducing

```sh
composer install && scripts/fetch-test-fixtures.sh
composer test && composer lint && composer analyse
cd tests/e2e && npm ci && ./serve.sh 8.3 9400 &   # then:
BASE=http://127.0.0.1:9400 node run.mjs
```

# Compatibility matrix

**Verified** = exercised in a run listed in [testing/test-results.md](testing/test-results.md). **Expected** = implemented against the plugin's documented hooks but not tested with that plugin installed. Treat *expected* entries as untested.

## Platform

| Component | Version | Status |
| --- | --- | --- |
| PHP | 7.4 | **Verified** — admin smoke test in WordPress; static analysis targets 7.4 |
| PHP | 8.3 | **Verified** — e2e suite (20 tests) and admin smoke test in WordPress 7.1.5 |
| PHP | 8.0 – 8.2, 8.4 | **Verified** for unit tests (GitHub Actions); not run inside WordPress |
| PHP | 8.6 | **Verified** for unit tests only |
| WordPress | 7.1.5 (Playground `latest`, 2026-12-03) | **Verified** — activation, admin screens, e2e suite |
| WordPress | 6.4 – 7.0 | Expected |
| Multisite | — | Expected |

`readme.txt` declares *Tested up to: 7.1*, matching the WordPress 7.1.5 the e2e suite ran against.

## SEO plugins

| Plugin | Robots | Canonical | Sitemap exclusion | hreflang | Status |
| --- | --- | --- | --- | --- | --- |
| WordPress core | ✓ | ✓ | ✓ | — | **Verified** — e2e: robots meta + X-Robots-Tag, canonical on same-URL replacement, core sitemap exclusion |
| Yoast SEO | ✓ | ✓ | ✓ | — | Expected |
| Rank Math | ✓ | ✓ | ✓ | — | Expected |
| All in One SEO | ✓ | ✓ | ✓ | — | Expected |
| SEOPress | ✓ | — | ✓ | — | Expected |
| WPML | — | — | — | ✓ | Expected |
| Polylang | — | — | — | ✓ | Expected |

## Caching

| Layer | Mechanism | Status |
| --- | --- | --- |
| WP Rocket, W3 Total Cache, WP Super Cache | `DONOTCACHEPAGE` / `Cache-Control` | Expected |
| LiteSpeed Cache | `litespeed_control_set_nocache` | Expected |
| Cloudflare APO | `cf-edge-cache: no-cache` | Expected |
| Nginx FastCGI / proxy cache | `X-Accel-Expires: 0` | Expected |
| CDN / reverse-proxy caches serving before PHP | not controllable by a plugin — configure the cache | n/a |

## Other

| Plugin | Status |
| --- | --- |
| WooCommerce (cart / checkout / account protected) | Expected |
| Cloudflare (header trust from published ranges) | **Verified** in unit tests (IpResolver) and e2e (trusted vs untrusted peer, loopback standing in for a Cloudflare edge); not verified against live Cloudflare |

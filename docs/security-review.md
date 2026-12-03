# Security and privacy review — 0.1.0

A self-review by the author, not an independent audit.

## Trust boundaries

| Input | Handling |
| --- | --- |
| `REMOTE_ADDR` | trusted |
| `X-Forwarded-For`, `X-Real-IP`, `Forwarded`, `CF-Connecting-IP`, `CF-IPCountry` | used **only** when the TCP peer is a configured proxy or in Cloudflare's ranges; chains walked right to left (unit-tested) |
| `Accept-Language` | parsed with length (1024 bytes) and tag (24) limits; never output unescaped |
| Cookies (`cgb_pref` etc.) | whitelisted keys, values validated against configured languages/regions |
| Rule JSON (REST, import) | sanitised field by field; unknown fields dropped; regex patterns validated and executed with a backtracking limit |
| Redirect URLs | host checked against the site's own hosts plus *allowed redirect hosts* (`Destinations`); welcome `cgb_return` values restricted to same-site paths; same-URL redirects skipped |
| Uploaded databases | extension and size checks, parsed and test-looked-up before an atomic rename into a deny-protected directory; the matching archive member is streamed into a temporary file and installed under a fixed canonical name (member paths are never used, so no path traversal) |
| Remote downloads | `wp_safe_remote_get`, HTTPS, MaxMind SHA-256 verification, timeouts |

## Admin and API

- All screens and the REST namespace require `manage_customgeoblock` (→ `manage_options`, filterable).
- Every admin-post action checks capability and a per-action nonce in one dispatcher.
- Output is escaped at the point of output; PHPCS (WordPress Security sniffs) reports no findings; remaining `phpcs:ignore` annotations each carry a reason.
- SQL uses `$wpdb->prepare` or integer-cast values; table names are internal.
- CSV export neutralises formula prefixes (`= + - @`, tab, CR).
- Destructive buttons use two-step confirmation; there are no browser dialogs.

## Availability and lockout

- Protected paths (admin, login, REST, cron, sitemaps, robots.txt, assets, checkout) are never acted on.
- Lockout checks simulate the administrator's own visit logged in and out before restrictions and rules are enabled.
- Recovery: `wp-config.php` constant, emergency switch, WP-CLI commands.
- Unknown values do not match by default, so a data-source outage does not block visitors.

## Secrets

- Credentials are encrypted with libsodium secretbox, keyed from the site's auth salt; never displayed after saving; excluded from exports and the diagnostics report. `wp-config.php` constants take precedence.
- Weakness: anyone with database access **and** `wp-config.php` salts can decrypt them. This is inherent to storing credentials in WordPress.

## Privacy

See [privacy.md](privacy.md): no logging by default, anonymised or no IPs when logging, retention enforced, no telemetry, external lookups only when configured.

## Supply chain

- No runtime dependencies; MaxMind and IP2Location readers are written in pure PHP.
- GitHub Actions are pinned to commit SHAs with read-only default permissions; the release workflow creates **draft** releases only.
- Dev dependencies (Composer, npm) are not shipped in the ZIP.

## Not done

- No independent penetration test or fuzzing of the database readers.
- Header spoofing is covered by one e2e test (untrusted peer) and the resolver unit tests; no broader adversarial testing.

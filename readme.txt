=== CustomGeoBlock ===
Contributors: maxhayim
Tags: geolocation, geoblocking, redirect, language, maintenance
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Global access control. Custom pages. Your rules. Show, redirect or restrict pages by country, language, IP or VPN, with per-page SEO control.

== Description ==

CustomGeoBlock decides, per request, what a visitor sees: the normal page, a custom page for their country or language, a redirect, a welcome page, a maintenance page, a notice, or an access-denied page.

**Nothing is active after installation.** Example rules are added disabled, and administrators can always reach the dashboard.

= Rules =

* Conditions: country, continent, region (ISO 3166-2), city, browser language (with q-values and script inference: zh-CN = zh-Hans), primary language, IP / CIDR / range, ASN, network provider, VPN / proxy / Tor / datacenter classification, page, post, post type, category, URL path (exact, prefix, wildcard, regex), homepage, WooCommerce pages, login state, role, first-time or returning visitor, visitor-selected language or region, cookies, date, time and weekday.
* AND / OR / NOT with nested groups, exceptions, URL scope, priorities, schedules with time zones.
* Unknown values (no database, private IP) do not match unless you choose otherwise.

= Actions =

* Allow, or block with HTTP 403 or 451 and your own page.
* Show a custom page at the same URL (the original URL stays indexable).
* Redirect — 302 by default; 301, 307 and 308 on request. Loop-safe; POST requests are not redirected.
* Welcome page: redirect-and-return, same-URL, or interstitial; per session, once, every N days or every visit.
* Conditional maintenance: HTTP 503 with Retry-After, never noindex.
* Banner and modal notices with accessible focus handling.

= Search engines =

Every page can have its own index / noindex, follow / nofollow, nosnippet, noimageindex, noarchive, snippet limits, canonical URL and per-engine directives (Google, Bing, Baidu, Yandex), sent as meta tags and X-Robots-Tag. noindex pages can be left out of sitemaps (WordPress core, Yoast SEO, Rank Math, All in One SEO, SEOPress) and hreflang (WPML, Polylang). Your homepage cannot be set to noindex without explicit confirmation.

= Detection =

* Cloudflare country headers (trusted only from Cloudflare's IP ranges).
* MaxMind GeoLite2 / GeoIP2 and IP2Location databases, read locally by built-in readers — no visitor data leaves your server.
* An optional HTTPS JSON service of your choice (disclosed as external).
* Official Tor exit list, MaxMind Anonymous IP, hosting ASNs and your own IP lists for VPN / proxy / datacenter classification, reported as detected, suspected, not detected or unknown.

= Also included =

IP allowlist and blocklist (CIDR, ranges, bulk import, expiry), geographic restrictions, a rule simulator, optional privacy-friendly logs and statistics, JSON import / export with backups, a language / region selector (shortcode, block, widget), multisite network defaults, a REST API, WP-CLI commands and an emergency switch.

= Privacy =

Logging is off by default. When enabled, IP addresses are not stored unless you choose anonymised or full addresses. CustomGeoBlock sets first-party cookies only for visitor choices, welcome pages and dismissed notices. Suggested privacy-policy text is added to Settings → Privacy. No data is sent to the plugin author.

== External services ==

CustomGeoBlock works fully offline. The following services are contacted **only if you configure them**:

* **MaxMind** (download.maxmind.com) — downloads GeoLite2 / GeoIP2 databases with your account ID and license key. No visitor data is sent. Terms: https://www.maxmind.com/en/geolite2/eula and https://www.maxmind.com/en/terms-of-use, privacy: https://www.maxmind.com/en/privacy-policy
* **IP2Location** (www.ip2location.com) — downloads databases with your token. No visitor data is sent. Terms: https://lite.ip2location.com/terms-of-use, privacy: https://www.ip2location.com/privacy-policy
* **Tor Project** (check.torproject.org) — downloads the public exit-node list. No visitor data is sent. Privacy: https://www.torproject.org/about/privacy_policy/
* **Cloudflare** (www.cloudflare.com/ips-v4, /ips-v6) — downloads Cloudflare's public IP ranges when "Behind Cloudflare" is on. No visitor data is sent. Privacy: https://www.cloudflare.com/privacypolicy/
* **Your own IP-list URLs** — downloaded as configured. No visitor data is sent.
* **Custom HTTP geolocation / network service** — if you enter one, the visitor's IP address is sent to that service on uncached lookups. You choose the service; review its terms and disclose it in your privacy policy.

== Installation ==

1. Upload the plugin through Plugins → Add New → Upload Plugin, or copy the `customgeoblock` folder to `wp-content/plugins/`.
2. Activate it.
3. Open CustomGeoBlock and complete the short setup.
4. Under Detection Providers, enable Cloudflare's country header or install a MaxMind GeoLite2 or IP2Location LITE database.
5. Add a rule (or add one from the example library), test it in the Rule Simulator, then enable it.

== Frequently Asked Questions ==

= Will this hurt my search rankings? =

Not by default. Redirects are temporary (302), noindex is only output on pages you set it on, maintenance responses are 503 with Retry-After and no noindex, and visitor-dependent responses are not cached for everyone. Search-engine crawlers are treated like any other visitor; rules that match "every US visitor" also match Googlebot from the US.

= I locked myself out. =

The dashboard and login page are never blocked. Otherwise add `define( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT', true );` to wp-config.php, or run `wp customgeoblock emergency-disable`.

= How accurate is VPN detection? =

No source is complete. Results are reported as detected, suspected, not detected or unknown; avoid blocking on suspicion alone.

= Does it work with page caching? =

CustomGeoBlock marks visitor-dependent responses as private / no-store and signals WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache and Cloudflare APO. Caches that answer before WordPress runs (Varnish, Nginx FastCGI cache, Cloudflare "cache everything") need bypass rules; see the caching documentation.

= Does it bundle a geolocation database? =

No. MaxMind GeoLite2 and IP2Location LITE are free with registration and are downloaded under your own account.

== Screenshots ==

1. Dashboard: enforcement status, your current visit, detection sources and 30-day statistics.
2. Rules list with the example library (examples are added disabled).
3. Visual rule builder: country OR browser language, with smart zh-CN = zh-Hans matching.
4. Rule simulator: a US visitor with a Chinese browser is redirected 302 to /zh-cn/; the destination is noindex, follow and excluded from the sitemap.
5. SEO & Indexing overview of pages with managed indexing.
6. Per-page SEO settings in the block editor.

== Changelog ==

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.1.0 =
First release.

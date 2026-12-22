<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/branding/logo-dark.svg">
    <img src="assets/branding/logo.svg" alt="CustomGeoBlock" width="520"/>
  </picture>
</p>

<p align="center">
  <strong>Global access control. Custom pages. Your rules.</strong>
</p>

<p align="center">
  <a href="https://wordpress.org/">
    <img src="https://img.shields.io/badge/WordPress-6.4%2B-blue" alt="WordPress Version">
  </a>
  <a href="https://www.php.net/">
    <img src="https://img.shields.io/badge/PHP-7.4%2B-777bb4" alt="PHP Version">
  </a>
  <a href="https://www.gnu.org/licenses/gpl-3.0.html">
    <img src="https://img.shields.io/badge/License-GPL--3.0--or--later-green" alt="License">
  </a>
  <img src="https://img.shields.io/badge/Multisite-supported-lightgrey" alt="Multisite">
  <img src="https://img.shields.io/badge/Price-free-brightgreen" alt="Free">
</p>

<h1>CustomGeoBlock</h1>

<p><strong>Website:</strong> <a href="https://maxhayim.github.io/wp-customgeoblock/">maxhayim.github.io/wp-customgeoblock</a></p>

<p>CustomGeoBlock is a free WordPress plugin that decides, per request, what a visitor sees: the normal page, a custom page for their country or language, a redirect, a welcome page, a maintenance page, a notice, or an access-denied page. Rules combine country, region, continent, browser language, IP ranges, ASN, VPN / proxy / Tor / datacenter classification, the requested URL, the user's role, cookies and time, with AND / OR / NOT and nested groups.</p>

<p>Every custom page keeps its own search-engine settings. You can give a Chinese landing page <code>noindex, follow</code> and keep it out of sitemaps, and your homepage stays exactly as indexable as it was. CustomGeoBlock never adds noindex to a page you did not configure, never sends noindex with a maintenance (503) response, and uses temporary (302) redirects by default.</p>

<p>Nothing is active after installation. Example rules — including Chinese-visitor examples — are added disabled, and an administrator can always reach the dashboard.</p>

> [!IMPORTANT]
> **Release status: 0.1.0 (first release, 2026-12-03).**
> Verified so far: unit tests, coding-standard and static-analysis checks, every admin screen on WordPress 7.1.5 under PHP 7.4 and 8.3, and the end-to-end suite (redirects, SEO isolation, sitemaps, protected paths, maintenance 503s, cache headers, header spoofing, emergency switch) on PHP 8.3.
> Not yet verified: multisite and third-party SEO / cache plugins. Details in [docs/testing/test-results.md](docs/testing/test-results.md).
> Compatibility with caching and SEO plugins is listed in the [compatibility matrix](docs/compatibility.md), separated into *verified* and *expected*.

<p align="center">
  <img src="docs/screenshots/screenshot-4.png" alt="Rule simulator: a US visitor with a Chinese browser is redirected 302 to /zh-cn/, which is noindex, follow and excluded from the sitemap" width="820"/>
</p>

<h2>Features</h2>

<ul>
  <li><strong>Visual rule builder.</strong> Conditions, exceptions and URL scope with AND / OR / NOT and nested groups, priorities with drag-and-drop or keyboard ordering, schedules with time zones, and live validation that warns about lockouts, permanent redirects and unreachable rules.</li>
  <li><strong>Actions.</strong> Allow; block (403 or 451) with a custom page; show a custom page at the same URL; redirect (302 by default, 301 / 307 / 308 on request); welcome page (redirect-and-return, same-URL or interstitial, per session / once / every N days); conditional maintenance (503 with <code>Retry-After</code>); banner or modal notices.</li>
  <li><strong>Detection.</strong> All ISO 3166-1 countries, ISO 3166-2 regions, continents, cities and ASNs from Cloudflare headers, MaxMind GeoLite2 / GeoIP2 or IP2Location LITE / commercial databases (read by built-in pure-PHP readers), or your own HTTPS JSON service. Browser languages are parsed from <code>Accept-Language</code> with quality values and BCP 47 script inference, so <code>zh-CN</code> matches <code>zh-Hans</code> and <code>zh-TW</code> matches <code>zh-Hant</code>.</li>
  <li><strong>VPN, proxy, Tor and datacenter classification.</strong> Each result is <em>detected</em>, <em>suspected</em>, <em>not detected</em> or <em>unknown</em>, from the official Tor exit list, MaxMind Anonymous IP, hosting ASNs, your own lists or an HTTP service. Rules decide how to treat each state.</li>
  <li><strong>Per-page SEO.</strong> index / noindex, follow / nofollow, nosnippet, noimageindex, noarchive, snippet and preview limits, canonical, per-engine directives (Google, Bing, Baidu, Yandex), meta tags and <code>X-Robots-Tag</code>, sitemap and hreflang exclusion — with integrations for Yoast SEO, Rank Math, All in One SEO, SEOPress, WPML and Polylang.</li>
  <li><strong>Safe by design.</strong> wp-admin, login, REST, cron, sitemaps, robots.txt, static files and WooCommerce checkout are never touched. Lockout checks before saving, an emergency switch, a <code>wp-config.php</code> constant and WP-CLI recovery commands.</li>
  <li><strong>Secure IP resolution.</strong> Forwarding headers are only trusted from configured proxies or Cloudflare's published ranges, so a visitor cannot pick their own country with a spoofed header.</li>
  <li><strong>Cache aware.</strong> Visitor-dependent responses are sent <code>private, no-store</code> with signals for WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed Cache and Cloudflare APO.</li>
  <li><strong>Rule simulator.</strong> Test any combination of country, language, IP, VPN status, role, date and URL and see the decision, the HTTP status, the robots directives on both the original and destination URL, and a trace of every rule.</li>
  <li><strong>Everything else.</strong> IP allowlist / blocklist with CIDR, ranges, bulk import and expiry; geographic restrictions; optional privacy-friendly logs and statistics; versioned JSON import / export with dry run and backups; a language / region selector shortcode, block and widget; multisite network defaults; REST API and WP-CLI; translations; WCAG-minded admin UI.</li>
</ul>

<h2>Installation</h2>

<ol>
  <li>Download <code>customgeoblock.zip</code> from the release and choose <strong>Plugins → Add New → Upload Plugin</strong>, or copy the <code>customgeoblock</code> folder to <code>wp-content/plugins/</code>.</li>
  <li>Activate it. Nothing changes for visitors yet.</li>
  <li>Open <strong>CustomGeoBlock</strong> and complete the short setup (how visitors reach the site, logging, caching).</li>
  <li>Under <strong>Detection Providers</strong>, enable Cloudflare's country header or install a free MaxMind GeoLite2 or IP2Location LITE database (upload, or enter your own free account credentials for automatic updates).</li>
</ol>

<p>Requirements: WordPress 6.4+, PHP 7.4+ (8.3 recommended). The <code>sodium</code> extension (bundled with PHP 7.2+) encrypts stored credentials; <code>intl</code> is optional and adds native language and country names.</p>

<h2>Example: Chinese visitors</h2>

<pre>
If   Country is China
OR   Browser language matches zh-Hans / zh   (catches visitors on a VPN)
Then Redirect 302 → /zh-cn/

/zh-cn/  →  noindex, follow · excluded from sitemaps · excluded from hreflang
/        →  unchanged, fully indexable
</pre>

<p>Add it from <strong>Rules → Example library</strong> (it arrives disabled), create <code>/zh-cn/</code> from the Chinese page template, test with the simulator, then enable it. Visitors can always return to the original site with the language selector.</p>

<h2>How a request is decided</h2>

<pre>
 Request ─▶ protected path? (admin, login, REST, sitemaps, robots.txt, assets, checkout) ─▶ untouched
              │ no
              ▼
 enforcement disabled? (emergency switch / CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT) ─▶ untouched
              │ no
              ▼
 IP / ASN allowlist ─▶ allow     IP / ASN blocklist ─▶ 403     geographic restrictions ─▶ 403 / 451
              │
              ▼
 rules by priority: notices collect, the first matching terminal rule decides
              │
              ▼
 cache isolation (private, no-store) ─▶ log / stats (optional) ─▶ response
</pre>

<p>Visitor attributes are resolved lazily: a site whose rules only look at the URL and browser language never opens a geolocation database.</p>

<h2>Recovery</h2>

<ul>
  <li>The dashboard and login page are never blocked: log in and disable the rule.</li>
  <li><code>define( 'CUSTOMGEOBLOCK_DISABLE_ENFORCEMENT', true );</code> in <code>wp-config.php</code>.</li>
  <li><code>wp customgeoblock emergency-disable</code>, <code>wp customgeoblock disable --all</code> or <code>wp customgeoblock reset-access</code>.</li>
</ul>

<h2>Documentation</h2>

<table>
  <tr><th>Topic</th><th>Document</th></tr>
  <tr><td>Getting started</td><td><a href="docs/getting-started.md">docs/getting-started.md</a></td></tr>
  <tr><td>Rules, conditions and actions</td><td><a href="docs/rules.md">docs/rules.md</a></td></tr>
  <tr><td>Languages and Chinese visitors</td><td><a href="docs/languages.md">docs/languages.md</a></td></tr>
  <tr><td>SEO and indexing</td><td><a href="docs/seo.md">docs/seo.md</a></td></tr>
  <tr><td>Caching</td><td><a href="docs/caching.md">docs/caching.md</a></td></tr>
  <tr><td>Detection providers and databases</td><td><a href="docs/providers.md">docs/providers.md</a></td></tr>
  <tr><td>VPN, proxy and Tor detection</td><td><a href="docs/vpn-detection.md">docs/vpn-detection.md</a></td></tr>
  <tr><td>IP resolution behind proxies</td><td><a href="docs/ip-resolution.md">docs/ip-resolution.md</a></td></tr>
  <tr><td>Privacy</td><td><a href="docs/privacy.md">docs/privacy.md</a></td></tr>
  <tr><td>Import / export</td><td><a href="docs/import-export.md">docs/import-export.md</a></td></tr>
  <tr><td>REST API</td><td><a href="docs/api.md">docs/api.md</a></td></tr>
  <tr><td>WP-CLI</td><td><a href="docs/wp-cli.md">docs/wp-cli.md</a></td></tr>
  <tr><td>Hooks for developers</td><td><a href="docs/developers.md">docs/developers.md</a></td></tr>
  <tr><td>Multisite</td><td><a href="docs/multisite.md">docs/multisite.md</a></td></tr>
  <tr><td>Troubleshooting</td><td><a href="docs/troubleshooting.md">docs/troubleshooting.md</a></td></tr>
  <tr><td>Compatibility matrix</td><td><a href="docs/compatibility.md">docs/compatibility.md</a></td></tr>
  <tr><td>Known limitations</td><td><a href="docs/limitations.md">docs/limitations.md</a></td></tr>
  <tr><td>Security and privacy review</td><td><a href="docs/security-review.md">docs/security-review.md</a></td></tr>
  <tr><td>Architecture decisions</td><td><a href="docs/adr/">docs/adr/</a></td></tr>
</table>

<h2>Development</h2>

<pre>
composer install
scripts/fetch-test-fixtures.sh   # MaxMind's public test databases (not committed)
composer test                    # PHPUnit
composer lint                    # WordPress Coding Standards + PHP 7.4 compatibility
composer analyse                 # PHPStan level 5
scripts/build.sh                 # dist/customgeoblock.zip, versioned ZIP, SHA256SUMS.txt
</pre>

<p>End-to-end tests run against WordPress Playground; see <a href="CONTRIBUTING.md">CONTRIBUTING.md</a>.</p>

<h2>Data sources and licences</h2>

<p>CustomGeoBlock bundles no geolocation databases. MaxMind GeoLite2 and IP2Location LITE are free with registration and are downloaded under your own account and licence terms (both require attribution — see <a href="docs/providers.md">docs/providers.md</a>). Bundled Cloudflare IP ranges are public data. The hosting-ASN list is a starting suggestion, not a classification feed.</p>

<h2>License</h2>

<p>CustomGeoBlock is licensed under the <a href="LICENSE">GNU General Public License v3.0 or later</a>.</p>
